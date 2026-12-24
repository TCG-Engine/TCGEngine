// Run from the repo root. ENGINES can select a comma-separated subset.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdtempSync, unlinkSync, readdirSync, rmdirSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { chromium, firefox, webkit } from 'playwright';

const root = process.cwd();
const sessionPath = mkdtempSync(join(tmpdir(), 'fab-roguelike-'));
let html, localHtml, disabledHtml, menuHtml;
function renderPage(local, packEnabled, page = 'Roguelike') {
    const host = local ? "$_SERVER['HTTP_HOST'] = 'localhost:3100';" : '';
    return execFileSync('php', ['-d', `session.save_path="${sessionPath}"`, '-r',
        `$_SERVER['DOCUMENT_ROOT'] = dirname(getcwd()); ${host} require 'SharedUI/Sites/FaBSim/${page}.php';`
    ], {encoding: 'utf8', env: {...process.env, FAB_ROGUELIKE_CONTENT_PACK_1: packEnabled ? '1' : '0'}});
}
try {
    menuHtml = renderPage(false, true, 'MainMenu');
    html = renderPage(false, true);
    localHtml = renderPage(true, true);
    disabledHtml = renderPage(true, false);
} finally {
    for (const entry of readdirSync(sessionPath)) unlinkSync(join(sessionPath, entry));
    rmdirSync(sessionPath);
}

const engines = { chromium, firefox, webkit };
const origin = 'https://fab-roguelike.test';
const localOrigin = 'http://localhost:3100';
const path = '/TCGEngine/SharedUI/Sites/FaBSim/Roguelike.php';
const menuPath = '/TCGEngine/SharedUI/Sites/FaBSim/MainMenu.php';
const powers = ['rogue604', 'rogue603', 'rogue707'];
const rewards = ['flying_kick_yellow', 'salt_the_wound_yellow', 'phoenix_flame_red', 'wounding_blow_red'];
const deckChoices = ['head_jab_blue', 'fyendals_fighting_spirit_red', 'brand_with_cinderclaw_red', 'rise_up_red'];
const marketStock = ['engulfing_flamewave_red', 'flex_claws_blue', 'breaking_point_red', 'hope_merchants_hood',
    'arcanite_skullcap', 'whisper_of_the_oracle_yellow', 'fyendals_fighting_spirit_blue', 'rogue603'];
const opponents = ['rogue027', 'rogue014', 'rogue020'];
const routeRows = [opponents, ['rogue016', 'rogue003'], ['rogue022', 'rogue018'], ['rogue024', 'rogue029'],
    ['rogue023', 'rogue030'], ['rogue017', 'rogue019'], ['rogue008']];
const saveKey = 'FaBSim:roguelike:v1';
const run = {
    id: 'a'.repeat(32), hero: 'fai', background: 'travelling_duo', health: 20, gold: 20,
    round: 0, rerolls: 2, majesticChance: 1, deck: ['head_jab_red'], gear: [], inventory: [],
    powers: [], market: null, route: routeRows, travel: [{
        kind: 'cards', mode: 'add', stock: powers, mandatory: true, reroll: { slots: ['Power', 'Power', 'Power'] }
    }]
};

async function loadRun(page, state, pageOrigin = origin, search = '') {
    await page.goto(pageOrigin + path + search);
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
                if (element.matches('.fab-run-map-marker > img') && getComputedStyle(button).overflow === 'hidden') continue;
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
            if (url.origin !== origin && url.origin !== localOrigin) return route.abort();
            if (url.pathname === menuPath) return route.fulfill({contentType: 'text/html', body: menuHtml});
            if (url.pathname === path) {
                const body = url.origin === localOrigin ? (url.search ? disabledHtml : localHtml) : html;
                return route.fulfill({contentType: 'text/html', body});
            }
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
        async function checkShortWindows(screen) {
            await page.locator('main img').evaluateAll(images => Promise.all(images.map(img => img.decode())));
            for (const [width, height] of [[1366, 640], [1280, 720], [1024, 576], [800, 600]]) {
                await page.setViewportSize({width, height});
                const overflow = await page.evaluate(() => {
                    const root = document.documentElement;
                    return [root.scrollWidth - root.clientWidth, root.scrollHeight - root.clientHeight];
                });
                assert.deepEqual(overflow, [0, 0], `${name} ${screen} overflow at ${width}×${height}`);
            }
        }
        await page.goto(origin + menuPath);
        await checkShortWindows('main menu');
        await page.goto(localOrigin + path);
        await checkShortWindows('hero selection');
        // Lexi has four backgrounds with long starting deck lists.
        await page.getByRole('button', {name: 'Lexi', exact: true}).press('Enter');
        await checkShortWindows('backgrounds');
        await page.locator('.fab-run-backgrounds button').first().press('Enter');
        await checkShortWindows('regions');
        await page.locator('.fab-solana').press('Enter');
        await checkShortWindows('starting powers');
        await page.locator('.fab-powers button').first().press('Enter');
        await checkShortWindows('opening map');
        await loadRun(page, null, localOrigin);
        await page.getByRole('button', {name: 'Fai', exact: true}).press('Enter');
        await page.locator('.fab-run-backgrounds button').first().press('Enter');
        await page.locator('.fab-savage').press('Enter');
        await page.locator('.fab-powers button').first().press('Enter');
        await checkShortWindows('Savage Lands arrival');
        await page.getByRole('button', {name: 'Continue to map'}).press('Enter');
        await checkShortWindows('Savage Lands map');
        for (const width of [1280, 320]) {
            await page.setViewportSize({width, height: 850});
            await loadRun(page, {...run, travel: [], battle: {opponent: 'rogue001', gameName: '998', authKey: 'test'}}, localOrigin);
            const testTools = page.locator('#fab-run-dev-tools');
            await testTools.locator('summary').click();
            const testPoint = testTools.getByLabel('Test point');
            const buttons = [
                testTools.getByRole('button', {name: 'Load test point'}),
                page.getByRole('button', {name: 'Resume match'}),
                page.getByRole('button', {name: 'Check result'}),
            ];
            assert.equal(await testPoint.evaluate(select => getComputedStyle(select).backgroundColor), 'rgb(33, 27, 22)');
            for (const button of buttons) {
                assert.equal(await button.evaluate(el => getComputedStyle(el).backgroundColor), 'rgb(41, 35, 29)');
            }
        }
        await page.setViewportSize({width: 390, height: 800});
        await loadRun(page, {...run, deck: ['head_jab_blue', 'head_jab_blue', ...Array(3).fill('head_jab_red'),
            'ancestral_empowerment_red', 'blaze_headlong_red', 'brand_with_cinderclaw_blue', 'brand_with_cinderclaw_red',
            'breaking_point_red', 'lava_burst_red', 'lava_vein_loyalty_blue', 'lava_vein_loyalty_red', 'leg_tap_yellow',
            'phoenix_flame_red', 'phoenix_form_red', 'razor_reflex_red', 'rise_from_the_ashes_red', 'wounding_blow_red'], powers: ['rogue603'],
            gear: ['ironrot_plate'], inventory: ['ironrot_plate'], travel: [],
            market: {id: 8, stock: ['hope_merchants_hood', 'arcanite_skullcap']}});
        await page.getByRole('button', {name: /Hope Merchant/}).click();
        await page.getByRole('button', {name: /Arcanite Skullcap/}).click();
        const stateAfterPurchases = await page.evaluate(key => JSON.parse(localStorage.getItem(key)), saveKey);
        assert.deepEqual(stateAfterPurchases.gear, ['ironrot_plate', 'hope_merchants_hood']);
        assert.deepEqual(stateAfterPurchases.inventory, ['ironrot_plate', 'hope_merchants_hood', 'arcanite_skullcap']);
        await page.getByRole('button', {name: /Cards in deck:/}).click();
        const inventoryDialog = page.getByRole('dialog', {name: 'Your deck, equipment, and powers'});
        const inventoryBoard = inventoryDialog.locator('.fab-inventory-slots');
        const equippedHood = inventoryBoard.getByRole('button', {name: /Hope Merchant.*Unequip/});
        assert.equal(await equippedHood.count(), 1);
        assert.equal(await inventoryBoard.innerText(), '', 'equipment slots should have no visible labels');
        assert.equal(await inventoryBoard.getByRole('group', {name: 'Arms, empty'}).count(), 1);
        assert.equal(await inventoryDialog.getByRole('heading', {name: 'Equipment', exact: true}).count(), 0);
        assert.equal(await inventoryDialog.getByRole('heading', {name: 'Inventory', exact: true}).count(), 1);
        assert.equal(await inventoryDialog.getByRole('heading', {name: 'Deck · 19 cards'}).count(), 1);
        assert.equal(await inventoryDialog.locator('.fab-inventory-deck li').count(), 16);
        assert.equal(await inventoryDialog.locator('[data-copies="2"] .fab-inventory-copy-count').textContent(), '×2');
        assert.equal(await inventoryDialog.locator('[data-copies="3"] .fab-inventory-copy-count').textContent(), '×3');
        assert.equal(await inventoryDialog.locator('.fab-inventory-copy-count').count(), 2);
        const blueCards = inventoryDialog.getByRole('img', {name: 'Head Jab · Blue, 2 copies', exact: true});
        assert.equal(await blueCards.count(), 1);
        assert.equal(await inventoryDialog.getByRole('img', {name: 'Head Jab · Red, 3 copies', exact: true}).count(), 1);
        assert.equal(await inventoryDialog.locator('[data-copies="2"]').getAttribute('aria-label'), 'Head Jab · Blue, 2 copies');
        assert.ok(await inventoryDialog.locator('.fab-inventory-powers small').textContent());
        const scrollBody = inventoryDialog.locator('.fab-run-dialog-body');
        await scrollBody.evaluate(body => Promise.all(body.getAnimations().map(animation => animation.finished)));
        const powerPanel = inventoryDialog.locator('.fab-inventory-powers');
        const deckPanel = inventoryDialog.locator('.fab-inventory-deck');
        const mobilePowers = await powerPanel.boundingBox();
        assert.ok(mobilePowers.y + mobilePowers.height < (await deckPanel.boundingBox()).y);
        assert.ok(await scrollBody.evaluate(body => body.scrollWidth <= body.clientWidth + 1));
        assert.equal(await scrollBody.evaluate(body => body.scrollTop), 0, 'inventory should open at the top');
        const closeInventory = inventoryDialog.getByRole('button', {name: 'Close'});
        const closeStyle = await closeInventory.evaluate(button => {
            const style = getComputedStyle(button);
            return [style.backgroundColor, style.borderTopWidth];
        });
        assert.deepEqual(closeStyle, ['rgba(0, 0, 0, 0)', '0px']);
        const closeAtTop = await closeInventory.boundingBox();
        const closeMark = await closeInventory.locator('.fab-inventory-close-mark').boundingBox();
        assert.ok(closeAtTop.width >= 44 && closeAtTop.height >= 44);
        assert.ok(Math.abs(closeAtTop.x + closeAtTop.width / 2 - closeMark.x - closeMark.width / 2) < 1);
        assert.ok(Math.abs(closeAtTop.y + closeAtTop.height / 2 - closeMark.y - closeMark.height / 2) < 1);
        await scrollBody.evaluate(body => { body.scrollTop = body.scrollHeight; });
        assert.ok(await scrollBody.evaluate(body => body.scrollTop > 0));
        assert.deepEqual(await closeInventory.boundingBox(), closeAtTop);
        await scrollBody.evaluate(body => { body.scrollTop = 0; });
        if (process.env.SHOTS_DIR) {
            await inventoryDialog.screenshot({path: join(process.env.SHOTS_DIR, `fab-inventory-${name}-390.png`)});
        }
        await page.setViewportSize({width: 1280, height: 850});
        const equipment = await inventoryDialog.locator('.fab-inventory-equipment').boundingBox();
        const deck = await deckPanel.boundingBox();
        const powersAboveDeck = await powerPanel.boundingBox();
        assert.ok(equipment.x + equipment.width < deck.x, 'inventory should show equipment and deck side by side');
        assert.ok(powersAboveDeck.x === deck.x && powersAboveDeck.y + powersAboveDeck.height < deck.y);
        const desktopClose = await closeInventory.boundingBox();
        assert.ok(powersAboveDeck.x + powersAboveDeck.width > desktopClose.x, 'Close should not reserve a column');
        const [head, chest, arms, legs, weapon, offHand] = await Promise.all(['head', 'chest', 'arms', 'legs', 'weapon', 'off-hand']
            .map(slot => inventoryBoard.locator(`[data-slot="${slot}"]`).boundingBox()));
        assert.ok(head.y < chest.y && chest.y < legs.y && head.x === chest.x && chest.x === legs.x);
        assert.ok(chest.y === arms.y && arms.x > chest.x);
        assert.ok(head.y === weapon.y && legs.y === offHand.y && weapon.x === arms.x && arms.x === offHand.x);
        const beforePreview = await scrollBody.boundingBox();
        await blueCards.first().evaluate(image => image.decode());
        await blueCards.first().hover();
        const preview = inventoryDialog.locator('.fab-inventory-preview');
        await preview.waitFor();
        assert.ok((await preview.boundingBox()).width > (await blueCards.first().boundingBox()).width);
        assert.deepEqual(await scrollBody.boundingBox(), beforePreview);
        await closeInventory.hover();
        await preview.waitFor({state: 'hidden'});
        if (process.env.SHOTS_DIR) {
            await inventoryDialog.screenshot({path: join(process.env.SHOTS_DIR, `fab-inventory-${name}-1280.png`)});
        }
        await inventoryDialog.getByRole('button', {name: /Arcanite Skullcap.*Equip/}).click();
        assert.equal(await inventoryBoard.getByRole('button', {name: /Arcanite Skullcap.*Unequip/}).count(), 1);
        assert.deepEqual(await page.evaluate(key => JSON.parse(localStorage.getItem(key)).gear, saveKey),
            ['ironrot_plate', 'arcanite_skullcap']);
        const handEquipment = await page.evaluate(() => {
            const content = JSON.parse(document.getElementById('fab-run-content').textContent);
            const events = window.createFaBRoguelikeEvents(content);
            const tryEquip = (gear, item) => events.take({gear, inventory: [...gear]}, item).gear;
            return [
                tryEquip([], 'voltaire_strike_twice'),
                tryEquip(['voltaire_strike_twice'], 'steelbraid_buckler'),
                tryEquip(['spiders_bite'], 'steelbraid_buckler'),
                tryEquip(['spiders_bite', 'steelbraid_buckler'], 'orbitoclast'),
                tryEquip(['steelbraid_buckler'], 'voltaire_strike_twice'),
                tryEquip(['spiders_bite'], 'orbitoclast'),
            ];
        });
        assert.deepEqual(handEquipment, [['voltaire_strike_twice'], ['voltaire_strike_twice'],
            ['spiders_bite', 'steelbraid_buckler'], ['spiders_bite', 'steelbraid_buckler'],
            ['steelbraid_buckler'], ['spiders_bite', 'orbitoclast']]);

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
                await page.keyboard.press('Tab');
                await flyingKick.focus();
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
            const map = page.getByRole('group', { name: 'Act I · Solana Frontier' });
            const markers = map.locator('button.fab-run-map-marker');
            const story = map.locator('.fab-run-map-story');
            const mapHeading = map.getByRole('heading', { name: 'Act I · Solana Frontier' });
            const stats = map.getByRole('group', { name: 'Run stats' });
            const life = stats.getByRole('img', { name: 'Life: 20' });
            const deckCounter = stats.getByRole('button', { name: 'Cards in deck: 1' });
            const door = map.getByRole('button', { name: 'Abandon run' });
            await door.locator('img').evaluate(icon => icon.decode());
            assert.equal(await stats.getByRole('img', { name: 'Gold: 20' }).count(), 1);
            assert.match(await life.evaluate(counter => getComputedStyle(counter).backgroundImage), /FaBSim\/Assets\/Icons\/health\.png/);
            const [statsBounds, titleBounds, bossBounds, mapBounds, doorBounds] = await Promise.all([
                stats.boundingBox(), mapHeading.boundingBox(), map.locator('.fab-run-map-marker').last().boundingBox(), map.boundingBox(), door.boundingBox()
            ]);
            assert.ok(statsBounds.x >= mapBounds.x && statsBounds.x + statsBounds.width <= titleBounds.x);
            assert.ok(titleBounds.x + titleBounds.width <= doorBounds.x && doorBounds.x + doorBounds.width <= mapBounds.x + mapBounds.width);
            assert.ok(Math.max(statsBounds.y + statsBounds.height, titleBounds.y + titleBounds.height) < bossBounds.y);
            assert.equal(await markers.count(), opponents.length);
            assert.equal(await map.locator('.fab-run-map-marker').count(), routeRows.flat().length);
            const inactiveIcon = map.locator('.fab-run-map-marker[data-state="ahead"] > span').first();
            assert.equal(await inactiveIcon.evaluate(icon => getComputedStyle(icon).cursor), 'default');
            assert.equal(await markers.first().evaluate(marker => getComputedStyle(marker).cursor), 'pointer');
            assert.deepEqual(await layoutErrors(markers), [], `${name} map at ${width}px`);
            assert.ok(await markers.evaluateAll(buttons => buttons.every(button => {
                const map = button.parentElement.getBoundingClientRect();
                const marker = button.getBoundingClientRect();
                const x = map.left + map.width * parseFloat(button.style.left) / 100;
                const y = map.top + map.height * parseFloat(button.style.top) / 100;
                return Math.abs(marker.left + marker.width / 2 - x) < 1
                    && Math.abs(marker.top + marker.height / 2 - y) < 1;
            })), `${name} map markers align with their paths at ${width}px`);
            await map.evaluate(async element => {
                const artwork = new Image();
                artwork.src = getComputedStyle(element).backgroundImage.match(/url\("(.*)"\)/)[1];
                await artwork.decode();
            });
            const ferry = markers.first();
            await ferry.waitFor();
            const portraits = markers.locator('img');
            assert.equal(await portraits.count(), opponents.length);
            await portraits.evaluateAll(images => Promise.all(images.map(image => image.decode())));
            assert.ok(await portraits.evaluateAll(images => images.every(image =>
                image.getBoundingClientRect().width > image.parentElement.getBoundingClientRect().width * 1.4
                && getComputedStyle(image.parentElement).overflow === 'hidden')));
            await ferry.scrollIntoViewIfNeeded();
            const beforeHover = await ferry.boundingBox();
            await ferry.hover();
            await map.getByText('Catch a ferry', { exact: true }).waitFor();
            assert.deepEqual(await ferry.boundingBox(), beforeHover);
            assert.deepEqual(await layoutErrors(markers), [], `${name} encounter hover at ${width}px`);
            await story.getByText(/Your search for Ira/).waitFor();
            await deckCounter.click();
            const inventory = page.getByRole('dialog', { name: 'Your deck, equipment, and powers' });
            await inventory.getByRole('img', {name: /Head Jab/}).waitFor();
            await page.keyboard.press('Escape');
            await inventory.waitFor({ state: 'hidden' });
            await door.click();
            const abandon = page.getByRole('dialog', { name: 'Abandon run?' });
            await abandon.getByText(/clears the run/).waitFor();
            await abandon.getByRole('button', { name: 'Close' }).click();
            await page.locator('.fab-run-dialog').waitFor({ state: 'detached' });
            assert.ok(await page.evaluate(key => localStorage.getItem(key), saveKey));
            if (process.env.SHOTS_DIR && [1280, 390].includes(width)) {
                await page.locator('.fab-run').screenshot({ path: join(process.env.SHOTS_DIR, `fab-encounter-${name}-${width}.png`) });
            }

            await door.focus();
            await page.keyboard.press('Tab');
            assert.ok(await markers.first().evaluate(button => button.matches(':focus-visible') && getComputedStyle(button).outlineStyle === 'solid'));
            await map.getByText('Catch a ferry', { exact: true }).waitFor();
            const start = page.waitForRequest(request => new URL(request.url()).pathname.endsWith('/Roguelike/api.php'));
            await page.keyboard.press('Enter');
            assert.equal((await start).postDataJSON().opponent, opponents[0]);
            await page.waitForURL('**/NextTurn.php?*');
            await page.goto(origin + path);
            const victory = page.getByText('You made sure the ferry made it to the other side safely, and defeated the pirate.', { exact: true });
            await victory.waitFor();
            assert.equal(await page.evaluate(key => JSON.parse(localStorage.getItem(key)).routeHistory[0], saveKey), opponents[0]);
            await reroll.click();
            await page.reload();
            await victory.waitFor();
            await skip.click();
            await victory.waitFor({ state: 'detached' });
            await loadRun(page, { ...run, round: 1, travel: [], routeHistory: {0: opponents[0]} });
            assert.equal(await map.getByRole('img', { name: /Encounter 1: .*defeated/ }).count(), 1);
            assert.equal(await markers.count(), routeRows[1].length);

            await loadRun(page, null);
            await page.goto(origin + menuPath);
            const campaign = page.locator('.fab-mode-roguelike');
            assert.match(await campaign.innerText(), /Start a run/);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            await page.locator('#deck-input').fill('Custom deck');
            assert.ok(await page.locator('#fab-default-deck').isHidden());
            await page.locator('#deck-input').fill('');
            assert.ok(await page.locator('#fab-default-deck').isVisible());
            await campaign.press('Enter');
            const setupCards = page.locator('.fab-run-image-choice');
            const chooseHero = page.getByRole('heading', { name: 'Choose a hero' });
            const chooseBackground = page.getByRole('heading', { name: 'Choose a background to begin' });
            const chooseRegion = page.getByRole('heading', { name: 'Choose a region' });
            const chooseFai = page.getByRole('button', { name: 'Fai', exact: true });
            const chooseBack = page.getByRole('button', { name: 'Back', exact: true });
            await page.getByText(/standing room only at Blackjack’s/).waitFor();
            await page.getByText(/What do they call you/).waitFor();
            assert.equal(await setupCards.count(), 7);
            await setupCards.locator('img').evaluateAll(images => Promise.all(images.map(image => image.decode())));
            assert.deepEqual(await layoutErrors(setupCards), [], `${name} hero choices at ${width}px`);
            await chooseFai.press('Enter');
            await page.getByText(/before you started taking contracts/).waitFor();
            assert.equal(await chooseHero.count(), 0);
            assert.ok(await chooseBackground.evaluate(heading => heading === document.activeElement));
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
                await duo.click();
                assert.ok(await chooseRegion.evaluate(heading => heading === document.activeElement));
                await chooseBack.click();
                await chooseBack.click();
                await chooseHero.waitFor();
                await chooseFai.click();
            }
            await duo.press('Enter');
            const frontier = page.getByRole('button', { name: /^Solana Frontier/ });
            const savage = page.getByRole('button', { name: /^Savage Lands/ });
            assert.deepEqual(await layoutErrors(frontier.or(savage)), [], `${name} region choices at ${width}px`);
            await frontier.press('Enter');
            await page.getByText(/The man smiles and hands you your reward/).waitFor();
            const newRun = await page.evaluate(key => JSON.parse(localStorage.getItem(key)), saveKey);
            assert.equal(newRun.hero, 'fai');
            assert.equal(newRun.health, 20);
            assert.equal(newRun.background, 'travelling_duo');
            assert.equal(newRun.campaign, 'solana_frontier');
            assert.equal(newRun.archiveFight, null);
            assert.equal(await setupCards.count(), 3);
            assert.equal(await setupCards.locator('.fab-run-power-rules').count(), 3);
            assert.deepEqual(await layoutErrors(setupCards), [], `${name} starting powers at ${width}px`);
            await page.goto(origin + menuPath);
            assert.match(await campaign.innerText(), /Continue run/);
            await campaign.click();
            await page.getByRole('heading', {name: 'Choose a starting power'}).waitFor();
            assert.deepEqual(await page.evaluate(key => JSON.parse(localStorage.getItem(key)), saveKey), newRun);
            const openingCards = await page.evaluate(key => {
                const {legacy} = JSON.parse(document.getElementById('fab-run-content').textContent);
                return JSON.parse(localStorage.getItem(key)).travel[0].stock.map(id => [id, legacy.powers[id].rarity]);
            }, saveKey);
            assert.ok(openingCards.every(([id, rarity]) => rarity === 'Common' && id !== 'rogue604'));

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

        await loadRun(page, {...run, gold: 2, travel: [{kind: 'event', id: 229}]});
        await page.getByRole('button', {name: 'Join the dice game'}).click();
        await page.getByRole('region', {name: 'Tavern gambler'}).getByText(/You wager 2 gold and win \d rerolls?\./).waitFor();

        await loadRun(page, {...run, deck: ['head_jab_red', 'head_jab_red'], travel: [{kind: 'event', id: 234}]});
        await page.getByRole('button', {name: 'Change a card’s pitch color'}).click();
        await page.getByRole('button', {name: 'Head Jab · Red', exact: true}).click();
        await page.getByRole('button', {name: 'Head Jab · Blue', exact: true}).click();
        await page.getByText('Head Jab · Red became Head Jab · Blue.', {exact: true}).waitFor();
        assert.deepEqual(await page.evaluate(key => JSON.parse(localStorage.getItem(key)).deck, saveKey), ['head_jab_blue', 'head_jab_red']);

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
        // An older save can still contain a selection from the former preview screen.
        await touchPage.evaluate(({ saveKey, opponent }) => {
            const savedRun = JSON.parse(localStorage.getItem(saveKey));
            localStorage.setItem(saveKey, JSON.stringify({...savedRun, encounterPreview: opponent}));
        }, { saveKey, opponent: opponents[0] });
        await touchPage.reload();
        await touchPage.locator('.fab-run-map-story').getByText(/Your search for Ira/).waitFor();
        assert.equal(await touchPage.locator('.fab-run-map-story').getByRole('button').count(), 0);
        const touchEncounter = touchPage.waitForRequest(request => request.url().endsWith('/Roguelike/api.php'));
        await touchPage.locator('button.fab-run-map-marker').first().tap();
        assert.equal((await touchEncounter).postDataJSON().opponent, opponents[0]);
        await touchPage.waitForURL('**/NextTurn.php?*');
        await touchPage.close();

        await loadRun(page, { ...run, travel: [] });
        await page.getByRole('button', { name: 'Abandon run', exact: true }).click();
        await page.getByRole('button', { name: 'Abandon this run' }).click();
        await page.getByRole('heading', { name: 'Choose a hero' }).waitFor();
        assert.equal(await page.evaluate(key => JSON.parse(localStorage.getItem(key)), saveKey), null);

        await page.getByRole('button', { name: 'Kano', exact: true }).click();
        const kanoBackgrounds = page.locator('.fab-run-backgrounds');
        await kanoBackgrounds.locator('img').evaluateAll(images => Promise.all(images.map(image => image.decode())));
        assert.deepEqual(await kanoBackgrounds.locator('img').evaluateAll(images => images.map(image => image.src.split('/').at(-1))),
            ['crucible_of_aetherweave.webp', 'waning_moon.webp', 'krakens_aethervein.webp']);
        await page.getByRole('button', { name: 'The Midnight Scholar', exact: true }).click();
        await page.getByRole('button', {name: /^Solana Frontier/}).click();
        await page.locator('.fab-run-image-choice').first().click();
        const kanoRun = await page.evaluate(key => JSON.parse(localStorage.getItem(key)), saveKey);
        const kanoEncounter = page.waitForRequest(request => request.url().endsWith('/Roguelike/api.php'));
        await page.locator('button.fab-run-map-marker').first().click();
        const kanoSetup = (await kanoEncounter).postDataJSON();
        assert.equal(kanoSetup.hero, 'kano');
        assert.equal(kanoSetup.background, 'midnight_scholar');
        assert.equal(kanoSetup.health, 15);
        assert.deepEqual(kanoSetup.gear, ['waning_moon', 'ironrot_plate']);
        assert.equal(kanoSetup.deck.length, 13);
        assert.ok(kanoSetup.deck.includes('emeritus_scolding_blue'));
        await page.waitForURL('**/NextTurn.php?*');

        await loadRun(page, null);
        await page.getByRole('button', { name: 'Dash', exact: true }).click();
        const dashWeapons = page.locator('.fab-run-backgrounds img');
        await dashWeapons.evaluateAll(images => Promise.all(images.map(image => image.decode())));
        assert.deepEqual(await dashWeapons.evaluateAll(images => images.map(image => image.src.split('/').at(-1))),
            ['teklo_plasma_pistol.webp', 'plasma_barrel_shot.webp', 'symbiosis_shot.webp']);
        await page.getByRole('button', { name: 'The Metrix Racer', exact: true }).click();
        await page.getByRole('button', {name: /^Solana Frontier/}).click();
        await page.locator('.fab-run-image-choice').first().click();
        const dashRun = await page.evaluate(key => JSON.parse(localStorage.getItem(key)), saveKey);
        const dashEncounter = page.waitForRequest(request => request.url().endsWith('/Roguelike/api.php'));
        await page.locator('button.fab-run-map-marker').first().click();
        const dashSetup = (await dashEncounter).postDataJSON();
        assert.equal(dashSetup.hero, 'dash');
        assert.equal(dashSetup.background, 'metrix_racer');
        assert.equal(dashSetup.health, 20);
        assert.deepEqual(dashSetup.gear, ['plasma_barrel_shot', 'ironrot_plate']);
        assert.equal(dashSetup.deck.length, 13);
        assert.ok(dashSetup.deck.includes('hyper_driver_red'));
        await page.waitForURL('**/NextTurn.php?*');

        for (const [hero, background, size] of [['Dash', 'The Metrix Racer', 23], ['Lexi', 'The Roadside Bandit', 22], ['Kano', 'The Aether Apprentice', 17]]) {
            await loadRun(page, null);
            await page.getByRole('button', {name: hero, exact: true}).click();
            await page.getByRole('button', {name: background, exact: true}).click();
            const expedition = page.getByRole('button', {name: /^Savage Lands/});
            assert.match(await expedition.innerText(), /Rations restore/);
            await expedition.click();
            await page.reload();
            const start = await page.evaluate(key => JSON.parse(localStorage.getItem(key)), saveKey);
            assert.equal(start.deck.length, size);
            if (hero === 'Kano') assert.deepEqual(start.gear, ['crucible_of_aetherweave']);
            else assert.deepEqual(start.gear.slice(-4), ['ironrot_plate', 'ironrot_helm', 'ironrot_gauntlet', 'ironrot_legs']);
            assert.deepEqual(start.inventory, start.gear);
        }

        await loadRun(page, null);
        await page.getByRole('button', { name: 'Arakni', exact: true }).click();
        const weapons = page.locator('.fab-run-backgrounds img');
        assert.deepEqual(await weapons.evaluateAll(images => images.map(image => image.src.split('/').at(-1))),
            ['scale_peeler.webp', 'nerve_scalpel.webp', 'orbitoclast.webp']);
        await page.getByRole('button', { name: 'The Doctor', exact: true }).click();
        await page.getByRole('button', {name: /^Solana Frontier/}).click();
        const arakniRun = await page.evaluate(key => JSON.parse(localStorage.getItem(key)), saveKey);
        assert.equal(arakniRun.archiveFight, null);
        assert.equal(arakniRun.health, 19);
        assert.deepEqual(arakniRun.gear, ['spiders_bite', 'nerve_scalpel', 'ironrot_plate']);
        await page.locator('.fab-run-image-choice').first().click();
        await page.getByRole('button', { name: /Cards in deck:/ }).click();
        const loadout = page.getByRole('dialog', { name: 'Your deck, equipment, and powers' });
        assert.equal(await loadout.locator('[data-slot="weapon"] button').count(), 1);
        assert.equal(await loadout.locator('[data-slot="off-hand"] button').count(), 1);
        await loadout.getByRole('button', { name: /Ironrot Plate.*Unequip/ }).click();
        await loadout.getByRole('button', { name: /Ironrot Plate.*Equip/ }).click();
        assert.deepEqual(await page.evaluate(key => JSON.parse(localStorage.getItem(key)).gear, saveKey), arakniRun.gear);
        await loadout.getByRole('button', { name: 'Close' }).click();
        const arakniEncounter = page.waitForRequest(request => request.url().endsWith('/Roguelike/api.php'));
        await page.locator('button.fab-run-map-marker').first().click();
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
        const world = page.getByRole('group', {name: 'World of Rathe'});
        const current = world.locator('[aria-current=location]');
        const savageLands = world.getByRole('button', {name: 'Travel to Savage Lands'});
        const metrix = world.getByRole('button', {name: 'Metrix, unavailable'});
        await world.waitFor();
        assert.equal(await current.getAttribute('aria-label'), 'Current location: Solana Frontier');
        assert.equal(await current.textContent(), '✕');
        assert.equal(await world.getByRole('button').count(), 3);
        await world.evaluate(async map => {
            const artwork = new Image();
            artwork.src = getComputedStyle(map).backgroundImage.match(/url\("(.*)"\)/)[1];
            await artwork.decode();
        });
        for (const width of [320, 900]) {
            await page.setViewportSize({width, height: 850});
            assert.deepEqual(await layoutErrors(world.getByRole('button')), [], `${name} world map at ${width}px`);
            const initialBox = await savageLands.boundingBox();
            const glow = await savageLands.evaluate(button => {
                const style = getComputedStyle(button, '::before');
                return {animation: style.animationName, opacity: Number(style.opacity)};
            });
            assert.equal(glow.animation, 'fab-world-gold-pulse');
            await page.waitForFunction(opacity => Math.abs(Number(getComputedStyle(
                document.querySelector('.fab-run-world-hotspot[data-state="available"]'), '::before')
                .opacity) - opacity) > .05, glow.opacity);
            await savageLands.hover();
            await page.waitForFunction(() => {
                const style = getComputedStyle(document.querySelector('.fab-run-world-hotspot[data-state="available"]'));
                return style.backgroundImage === 'none' && style.backgroundColor === 'rgba(255, 208, 93, 0.4)';
            });
            assert.deepEqual(await savageLands.boundingBox(), initialBox);
            if (process.env.SHOTS_DIR) {
                await page.locator('.fab-run').screenshot({path: join(process.env.SHOTS_DIR, `fab-world-${name}-${width}.png`)});
            }
            const labelsOverlap = await world.locator('.fab-run-world-hotspot').evaluateAll(hotspots => {
                const bounds = hotspots.map(hotspot => hotspot.getBoundingClientRect());
                return bounds.some((a, i) => bounds.slice(i + 1).some(b =>
                    a.left < b.right && a.right > b.left && a.top < b.bottom && a.bottom > b.top));
            });
            assert.equal(labelsOverlap, false, `${name} world labels at ${width}px`);
        }
        await page.emulateMedia({reducedMotion: 'reduce'});
        assert.equal(await savageLands.evaluate(button => getComputedStyle(button, '::before').animationName), 'none');
        await page.emulateMedia({reducedMotion: 'no-preference'});
        await metrix.click();
        assert.equal(await page.locator('#fab-run-status').textContent(), 'Metrix is not yet available.');
        await page.reload();
        await savageLands.press('Enter');
        const arrival = page.getByRole('region', {name: 'Act II · Savage Lands'});
        await arrival.getByText(/A Gougemoor hunting party went upriver/).waitFor();
        const continueToMap = arrival.getByRole('button', {name: 'Continue to map'});
        const actEntry = await page.evaluate(key => JSON.parse(localStorage.getItem(key)), saveKey);
        assert.equal(actEntry.health, 14);
        assert.equal(actEntry.gold, run.gold);
        assert.deepEqual(actEntry.deck, run.deck);
        assert.deepEqual(actEntry.world, {location: 'savage_lands', completed: []});
        const localMap = page.getByRole('group', {name: 'Act II · Savage Lands'});
        assert.equal(await localMap.count(), 0);
        await page.reload();
        await continueToMap.waitFor();
        const arrivalArt = arrival.getByRole('img', {name: /misty clearing/});
        assert.ok((await arrivalArt.getAttribute('src')).endsWith('/Playmats/Savage-Lands.webp'));
        await arrivalArt.evaluate(image => image.decode());
        for (const width of [320, 900]) {
            await page.setViewportSize({width, height: 850});
            assert.deepEqual(await layoutErrors(continueToMap), [], `${name} act arrival at ${width}px`);
            if (process.env.SHOTS_DIR) {
                await arrival.screenshot({path: join(process.env.SHOTS_DIR, `fab-arrival-${name}-${width}.png`)});
            }
        }
        await continueToMap.press('Enter');
        await localMap.waitFor();
        assert.equal(await arrival.count(), 0);
        assert.equal(await localMap.locator('.fab-run-map-field [data-kind="event"]').count(), 6);
        assert.equal(await localMap.locator('.fab-run-map-field [data-kind="hunt"]').count(), 4);
        assert.equal(await localMap.locator('.fab-run-map-field [data-kind="combat"]').count(), 5);
        assert.equal(await localMap.locator('.fab-run-map-story button').count(), 0);
        await page.reload();
        await localMap.waitFor();
        assert.equal(await arrival.count(), 0);
        await localMap.evaluate(async map => {
            const artwork = new Image();
            artwork.src = getComputedStyle(map).backgroundImage.match(/url\("(.*)"\)/)[1];
            await artwork.decode();
        });
        assert.ok((await localMap.evaluate(map => getComputedStyle(map).backgroundImage)).includes('/SavageLandsRoute-v3.webp'));
        for (const width of [320, 900]) {
            await page.setViewportSize({width, height: 850});
            assert.deepEqual(await layoutErrors(localMap.locator('button.fab-run-map-marker')), [],
                `${name} Savage Lands route at ${width}px`);
            if (process.env.SHOTS_DIR) {
                await localMap.screenshot({path: join(process.env.SHOTS_DIR, `fab-savage-route-${name}-${width}.png`)});
            }
        }
        const openingMapSave = await page.evaluate(key => JSON.parse(localStorage.getItem(key)), saveKey);
        openingMapSave.route = [['rogue001', 'rogue004'], ['rogue033', 'rogue034'], ['rogue040']];
        await loadRun(page, openingMapSave);
        const riverbank = localMap.getByRole('button', {name: /^Follow the riverbank/});
        const brawnhide = localMap.getByRole('button', {name: /^Cross the brawnhide trail/});
        const woottonhogNote = localMap.getByText(/Stony Woottonhog gets/);
        const bigHornNote = localMap.getByText(/Big Horn can go again/);
        await riverbank.hover();
        assert.equal(await woottonhogNote.count(), 0);
        await localMap.getByRole('button', {name: 'Scarborough’s Forward Camp'}).click();
        await page.getByRole('button', {name: /Reveal the opening threats and gain one reward reroll/}).waitFor();
        await page.getByRole('button', {name: 'Study the expedition notes'}).click();
        const campResult = page.getByRole('region', {name: 'Scarborough’s Forward Camp'});
        assert.equal(await campResult.locator('.fab-run-map-story p').count(), 1);
        await campResult.getByText('Scarborough’s notes reveal the opening threats. You gain one reward reroll.', {exact: true}).waitFor();
        const campArt = campResult.locator('.fab-run-card-scene img');
        assert.ok((await campArt.getAttribute('src')).endsWith('/seek_horizon_red.webp'));
        await campArt.evaluate(image => image.decode());
        for (const width of [320, 900]) {
            await page.setViewportSize({width, height: 850});
            assert.deepEqual(await layoutErrors(campResult.getByRole('button')), []);
            if (process.env.SHOTS_DIR) {
                await campResult.screenshot({path: join(process.env.SHOTS_DIR, `fab-camp-notes-${name}-${width}.png`)});
            }
        }
        await page.reload();
        await campResult.getByRole('button', {name: 'Continue to map'}).click();
        await woottonhogNote.waitFor({state: 'hidden'});
        await bigHornNote.waitFor({state: 'hidden'});
        for (const width of [320, 900]) {
            await page.setViewportSize({width, height: 850});
            await riverbank.hover();
            await woottonhogNote.waitFor();
            await bigHornNote.waitFor({state: 'hidden'});
            await brawnhide.hover();
            await bigHornNote.waitFor();
            await woottonhogNote.waitFor({state: 'hidden'});
        }
        await page.mouse.move(0, 0);
        await bigHornNote.waitFor({state: 'hidden'});
        await page.keyboard.press('Tab');
        await riverbank.focus();
        await woottonhogNote.waitFor();

        const fordResult = page.getByRole('region', {name: 'Bloodroot Ford'});
        await loadRun(page, {...openingMapSave, travel: [
            {kind: 'regionalResult', id: 'bloodroot_ford', text: 'You find 3 gold in the abandoned pack.', art: 'gold'}
        ]});
        await fordResult.getByText('You find 3 gold in the abandoned pack.').waitFor();
        const goldArt = fordResult.locator('img[src$="/gold.webp"]');
        await goldArt.evaluate(image => image.decode());
        await loadRun(page, openingMapSave);

        await localMap.locator('.fab-run-map-field').getByRole('button', {name: 'Bloodroot Ford'}).click();
        await page.getByRole('button', {name: /2 in 3 chance of finding 3 gold/}).waitFor();
        await page.getByRole('button', {name: /Woottonhog or Brawnhide gets −2 power/}).waitFor();
        await page.getByRole('button', {name: 'Wade across and wash away your scent'}).click();
        await fordResult.getByText(/its first attack has 2 less power/).waitFor();
        await fordResult.getByRole('button', {name: 'Continue to map'}).click();
        await localMap.getByRole('img', {name: 'Travel event: Bloodroot Ford, visited'}).waitFor();
        await page.getByRole('button', {name: /Barraging Brawnhide, 14 life, 5 gold/}).click();
        await page.getByText('14 life · 5 gold on victory', {exact: true}).waitFor();
        await page.getByText(/weakens the Brawnhide/).waitFor();
        const regionalEncounter = page.waitForRequest(request => request.postDataJSON()?.action === 'start');
        await page.getByRole('button', {name: 'Play Encounter'}).click();
        const regionalStart = (await regionalEncounter).postDataJSON();
        assert.equal(regionalStart.act, 'savage_lands');
        assert.equal(regionalStart.round, 0);
        assert.equal(regionalStart.opponent, 'rogue004');
        assert.equal(regionalStart.health, 14);
        assert.equal(regionalStart.washedScent, true);
        await page.waitForURL('**/NextTurn.php?*');
        await page.goto(origin + path);
        await page.getByText(/The brawnhide crashes through the brush/).waitFor();
        assert.equal(await page.evaluate(key => JSON.parse(localStorage.getItem(key)).gold, saveKey), run.gold + 5);
        await page.getByRole('button', {name: 'Skip', exact: true}).click();
        await localMap.getByRole('button', {name: 'Wintergold in Bloom'}).click();
        await page.getByRole('button', {name: 'Recover 2 life and pack a Sigil of Solace'}).click();
        const bloomResult = page.getByRole('region', {name: 'Wintergold in Bloom'});
        await bloomResult.getByText('You add a Sigil of Solace to your deck. You recover 2 life.', {exact: true}).waitFor();
        await bloomResult.getByRole('button', {name: 'Continue to map'}).click();
        await page.getByRole('button', {name: /Hecklers at Dawn, 17 life/}).click();
        await page.getByText(/A raider steps out of a tent/).waitFor();
        await page.getByText(/The raiders start with Head Jab/).waitFor();
        const hecklerRequest = page.waitForRequest(request => request.postDataJSON()?.action === 'start');
        await page.getByRole('button', {name: 'Play Encounter'}).click();
        const hecklerStart = (await hecklerRequest).postDataJSON();
        assert.equal(hecklerStart.round, 1);
        assert.equal(hecklerStart.opponent, 'rogue033');
        assert.equal(hecklerStart.health, 16);
        assert.ok(hecklerStart.deck.includes('sigil_of_solace_red'));
        await page.waitForURL('**/NextTurn.php?*');
        await page.goto(origin + path);
        await page.getByText(/The last raider ducks into the brush/).waitFor();
        await page.getByRole('button', {name: 'Skip', exact: true}).click();
        await localMap.getByRole('button', {name: /Stampede Alpha, 25 life/}).click();
        await page.getByRole('heading', {name: 'Stampede Alpha', exact: true}).waitFor();
        const medic = page.getByRole('button', {name: /Pay 5 gold to recover/});
        await medic.click();
        await page.getByText('The medic has used the last bandage.').waitFor();
        assert.equal(await medic.count(), 0);
        await page.getByRole('button', {name: 'Back', exact: true}).click();
        await localMap.getByRole('button', {name: 'Trapped Pathway'}).waitFor();
        await localMap.getByRole('button', {name: 'The Boneyard Tribute'}).click();
        await page.getByRole('button', {name: /Pay 2 gold for safe passage/}).click();
        await page.getByRole('region', {name: 'The Boneyard Tribute'}).getByRole('button', {name: 'Continue to map'}).click();
        await localMap.getByRole('button', {name: /Follow the shed scales/}).click();
        const detourRequest = page.waitForRequest(request => request.postDataJSON()?.action === 'start');
        await page.getByRole('button', {name: 'Play Encounter'}).click();
        const detourStart = (await detourRequest).postDataJSON();
        assert.equal(detourStart.round, 2);
        assert.equal(detourStart.opponent, 'rogue035');
        await page.waitForURL('**/NextTurn.php?*');
        await page.goto(origin + path);
        await page.getByRole('button', {name: 'Scabskin Leathers'}).click();
        assert.ok(await page.evaluate(key => JSON.parse(localStorage.getItem(key)).inventory.includes('scabskin_leathers'), saveKey));
        assert.ok(await page.evaluate(key => JSON.parse(localStorage.getItem(key)).gear.includes('scabskin_leathers'), saveKey));
        await localMap.getByRole('img', {name: /Optional hunt: Rek’vas Venomscale, defeated/}).waitFor();
        await page.getByRole('button', {name: /Stampede Alpha, 25 life/}).click();
        assert.equal(await medic.count(), 0);
        const bossEncounter = page.waitForRequest(request => request.postDataJSON()?.action === 'start');
        await page.getByRole('button', {name: 'Play Encounter'}).click();
        assert.equal((await bossEncounter).postDataJSON().opponent, 'rogue040');
        await page.waitForURL('**/NextTurn.php?*');
        await page.goto(origin + path);
        await world.waitFor();
        assert.equal(await current.getAttribute('aria-label'), 'Current location: Savage Lands');
        assert.equal(await savageLands.count(), 0);
        assert.deepEqual(await page.evaluate(key => JSON.parse(localStorage.getItem(key)).world.completed, saveKey), ['savage_lands']);

        await loadRun(page, null);
        await page.getByRole('button', {name: 'Fai', exact: true}).click();
        await page.getByRole('button', {name: 'The Travelling Duo', exact: true}).click();
        await page.getByRole('button', {name: /^Savage Lands/}).click();
        const fresh = await page.evaluate(key => JSON.parse(localStorage.getItem(key)), saveKey);
        assert.equal(fresh.campaign, 'savage_lands');
        assert.equal(fresh.act, 'savage_lands');
        assert.equal(fresh.health, 20);
        assert.deepEqual(fresh.route.map(row => row.length), [2, 2, 2, 2, 2, 2, 1]);
        assert.deepEqual(fresh.huntRoute[3].length, 2);
        assert.deepEqual(fresh.huntRoute[6].length, 2);
        await page.locator('.fab-run-image-choice').first().click();
        await page.getByRole('button', {name: 'Continue to map'}).click();
        const campaignMap = page.getByRole('group', {name: 'Savage Lands', exact: true});
        assert.equal(await campaignMap.locator('[data-kind="combat"]').count(), 13);
        assert.equal(await campaignMap.locator('[data-kind="hunt"]').count(), 4);
        await page.reload();
        await campaignMap.waitFor();
        const reloaded = await page.evaluate(key => JSON.parse(localStorage.getItem(key)), saveKey);
        assert.deepEqual(reloaded.route, fresh.route);
        assert.deepEqual(reloaded.huntRoute, fresh.huntRoute);
        const legacyRoute = fresh.route.map((row, round) => round === 0 ? ['rogue001', 'rogue004', 'rogue038'] : row);
        await loadRun(page, {...reloaded, route: legacyRoute, battle: null, encounterPreview: 'rogue038'});
        const migrated = await page.evaluate(key => JSON.parse(localStorage.getItem(key)), saveKey);
        assert.equal(migrated.route[0].length, 2);
        assert.ok(migrated.route[0].includes('rogue038'), 'Keep the encounter already selected in an older save');
        reloaded.route[0] = ['rogue001', 'rogue004'];
        reloaded.route[3] = ['rogue033', 'rogue034'];
        reloaded.huntRoute[3] = ['rogue035', 'rogue036'];
        const ward = page.getByRole('button', {name: /Pay 6 gold for Ward of Protection/});
        const campPreview = {...reloaded, round: 3, travel: [], gold: 5};
        const shop = campaignMap.getByRole('button', {name: /^Shop · Lost Camp Outfitter/});
        await loadRun(page, campPreview);
        await shop.click();
        await ward.waitFor();
        await ward.getByText(/Limited to 4 uses per fight/).waitFor();
        assert.ok(await ward.isDisabled());
        await loadRun(page, {...campPreview, gold: 8});
        await shop.click();
        await page.getByRole('button', {name: /Refresh stock/}).click();
        const rolled = await page.evaluate(key => JSON.parse(localStorage.getItem(key)).market, saveKey);
        await page.reload();
        await page.getByRole('button', {name: 'Leave the market'}).click();
        await shop.click();
        assert.deepEqual(await page.evaluate(key => JSON.parse(localStorage.getItem(key)).market, saveKey), rolled);
        await ward.click();
        await ward.waitFor({state: 'detached'});
        const protectedRun = await page.evaluate(key => JSON.parse(localStorage.getItem(key)), saveKey);
        assert.equal(protectedRun.gold, 0);
        assert.ok(protectedRun.powers.includes('rogue709'));
        await loadRun(page, reloaded);
        for (const width of [320, 900]) {
            await page.setViewportSize({width, height: 850});
            assert.deepEqual(await layoutErrors(campaignMap.locator('button.fab-run-map-marker')), [],
                `${name} standalone Savage Lands route at ${width}px`);
        }
        async function playSavageFight(opponentName, id, round, prize = '') {
            await campaignMap.getByRole('button', {name: opponentName}).click();
            const rations = {rogue033: 4, rogue045: 6, rogue047: 4}[id];
            if (rations) await page.getByText(`Trail rations restore ${rations} life on victory`, {exact: false}).waitFor();
            else assert.equal(await page.getByText(/Trail rations restore .* on victory/).count(), 0);
            const start = page.waitForRequest(request => request.postDataJSON()?.action === 'start');
            await page.getByRole('button', {name: 'Play Encounter'}).click();
            const fields = (await start).postDataJSON();
            assert.equal(fields.campaign, 'savage_lands');
            assert.equal(fields.opponent, id);
            assert.equal(fields.round, round);
            await page.waitForURL('**/NextTurn.php?*');
            await page.goto(origin + path);
            if (round !== 6 || id !== 'rogue040') {
                await page.getByRole('button', {name: prize || 'Skip', exact: true}).click();
            }
        }
        await playSavageFight(/Woottonhog, 10 life/, 'rogue001', 0);
        await playSavageFight(/Scarbit Pair, 12 life/, 'rogue041', 1);
        await campaignMap.getByRole('button', {name: /Avalanche Caller, 16 life/}).click();
        await page.getByText(/Rockslide — Once per turn, the Caller can pay 1 resource/).waitFor();
        await page.getByRole('button', {name: 'Back', exact: true}).click();
        await playSavageFight(/Togark the Wrangler, 16 life/, 'rogue043', 2);
        async function checkHuntRows() {
            const labels = campaignMap.locator('.fab-run-hunt-label');
            assert.deepEqual(await labels.allTextContents(), ['Optional hunt', 'Optional hunt']);
            assert.equal(await campaignMap.getByRole('button', {name: /^Optional hunt:/}).count(), 2);
            for (const [width, height] of [[320, 850], [800, 600], [1280, 720]]) {
                await page.setViewportSize({width, height});
                assert.ok(await labels.evaluateAll(elements => elements.every(label => {
                    const box = label.getBoundingClientRect();
                    return box.width > 0 && box.height > 0 && [...label.parentElement.querySelectorAll('.fab-run-map-marker')].every(marker => {
                        const other = marker.getBoundingClientRect();
                        return box.right <= other.left || box.left >= other.right || box.bottom <= other.top || box.top >= other.bottom;
                    });
                })), `${name} hunt labels overlap markers at ${width}px`);
            }
        }
        await checkHuntRows();
        await shop.click();
        const firstStock = await page.evaluate(key => JSON.parse(localStorage.getItem(key)).market, saveKey);
        await page.getByRole('button', {name: 'Leave the market'}).click();
        await playSavageFight(/Rek’vas Venomscale, 19 life/, 'rogue035', 3, 'Scabskin Leathers');
        await campaignMap.getByRole('img', {name: /Rek’vas Venomscale, defeated/}).waitFor();
        await playSavageFight(/Hecklers at Dawn, 17 life/, 'rogue033', 3);
        await campaignMap.getByRole('button', {name: 'The Hunters’ Supply Cache'}).click();
        await page.getByRole('button', {name: 'Browse the supplies'}).click();
        await page.getByText(/The quartermaster opens a dented chest/).waitFor();
        assert.deepEqual(await page.evaluate(key => JSON.parse(localStorage.getItem(key)).market, saveKey), firstStock);
        await page.getByRole('button', {name: /^Remove a card/}).click();
        await page.getByRole('button', {name: 'Back to supplies'}).click();
        await page.getByRole('button', {name: 'Leave the cache'}).click();
        await playSavageFight(/The Boneyard Keeper, 18 life/, 'rogue045', 4);
        await playSavageFight(/The Gougemoor High Roller, 24 life/, 'rogue047', 5);
        await campaignMap.getByRole('button', {name: /^Shop · Last Fire Trader/}).click();
        const acorn = page.getByRole('button', {name: /Pay 3 gold for Acorn of Korshem/});
        await page.getByRole('button', {name: /Pay 2 gold for Sown Seed/}).waitFor();
        await page.getByRole('button', {name: /Pay 4 gold to recover/}).waitFor();
        await acorn.click();
        assert.equal(await acorn.count(), 0);
        await page.getByRole('button', {name: 'Leave the market'}).click();
        await checkHuntRows();
        await campaignMap.getByRole('button', {name: /Rhinar, 22 life/}).click();
        await page.getByText(/Optional hunt · You can skip this fight/).waitFor();
        assert.equal(await acorn.count(), 0);
        assert.ok(await page.evaluate(key => JSON.parse(localStorage.getItem(key)).powers.includes('rogue701'), saveKey));
        await page.getByText(/Intimidate can temporarily banish/).waitFor();
        await page.getByText('Victory reward · Raven\'s Heart').waitFor();
        await page.getByRole('button', {name: 'Back', exact: true}).click();
        await playSavageFight(/Rhinar, 22 life/, 'rhinar', 6, "Raven's Heart");
        await campaignMap.getByRole('img', {name: /Rhinar, defeated/}).waitFor();
        await playSavageFight(/Stampede Alpha, 25 life/, 'rogue040', 6);
        await page.getByText('Run complete. You won the final encounter.', {exact: true}).waitFor();
        const finished = await page.evaluate(key => JSON.parse(localStorage.getItem(key)), saveKey);
        assert.equal(Object.keys(finished.routeHistory).length, 7);
        assert.deepEqual(finished.regionalHunts, {3: 'rogue035', 6: 'rhinar'});
        assert.equal(await world.count(), 0);

        await loadRun(page, {...run, campaign: 'solana_frontier', round: 6, travel: [], battle: {opponent: 'rogue008'}});
        await page.getByText('Run complete. You won the final encounter.', {exact: true}).waitFor();
        assert.equal(await world.count(), 0);

        await loadRun(page, {...run, round: 6, travel: [], result: 'won', finalOpponent: 'rogue008'});
        await savageLands.waitFor();
        assert.equal(await current.getAttribute('aria-label'), 'Current location: Solana Frontier');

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
        await page.goto(origin + path);
        assert.equal(await page.locator('#fab-run-dev-tools').count(), 0);

        await page.setViewportSize({width: 320, height: 850});
        await loadRun(page, {...run, travel: []}, localOrigin);
        const tools = page.locator('#fab-run-dev-tools');
        const picker = tools.getByLabel('Test point');
        const loadPoint = tools.getByRole('button', {name: 'Load test point'});
        await tools.locator('summary').click();
        await picker.selectOption({label: 'After defeating Ira'});
        await loadPoint.click();
        await page.getByRole('heading', {name: 'World of Rathe'}).waitFor();
        assert.deepEqual(await layoutErrors(loadPoint), []);
        await page.reload();
        await page.getByRole('heading', {name: 'World of Rathe'}).waitFor();
        assert.deepEqual(await page.evaluate(key => JSON.parse(localStorage.getItem(key)), saveKey), {...run, travel: []});

        await picker.selectOption({label: 'Round 7 · Ira'});
        await loadPoint.click();
        await page.getByRole('heading', {name: 'Ira', exact: true}).waitFor();
        const iraRequest = page.waitForRequest(request => request.postDataJSON()?.action === 'start');
        await page.getByRole('button', {name: 'Play Encounter'}).click();
        const iraStart = (await iraRequest).postDataJSON();
        assert.equal(iraStart.round, 6);
        assert.equal(iraStart.opponent, 'rogue008');
        await page.waitForURL('**/NextTurn.php?*');
        await page.goto(localOrigin + path);
        await page.getByRole('heading', {name: 'World of Rathe'}).waitFor();
        await picker.selectOption({label: 'Savage Lands arrival'});
        await loadPoint.click();
        await page.getByRole('button', {name: 'Continue to map'}).waitFor();
        await picker.selectOption({label: 'Haldor Root Warren'});
        await loadPoint.click();
        await page.getByRole('button', {name: 'Remove a card from your deck'}).click();
        const warrenResult = page.getByRole('region', {name: 'Haldor Root Warren'});
        await warrenResult.getByRole('button', {name: 'Continue', exact: true}).click();
        await page.locator('.fab-run-card-choices > button').first().click();
        await warrenResult.getByText(/was removed from your deck/).waitFor();
        await warrenResult.getByRole('button', {name: 'Continue to map'}).click();
        await campaignMap.waitFor();
        await picker.selectOption({label: 'Round 7 · Stampede Alpha'});
        await loadPoint.click();
        await page.getByRole('heading', {name: 'Stampede Alpha', exact: true}).waitFor();
        await tools.getByRole('button', {name: 'Exit test run'}).click();
        await page.getByRole('heading', {name: 'Act I · Solana Frontier'}).waitFor();
        assert.deepEqual(await page.evaluate(key => JSON.parse(localStorage.getItem(key)), saveKey), {...run, travel: []});

        await loadRun(page, {...run, round: 6, travel: [], battle: {opponent: 'rogue008'}}, localOrigin, '?pack-disabled');
        await page.getByText('Run complete. You won the final encounter.', {exact: true}).waitFor();
        const farewell = page.getByText(/We have a lot more in the works/);
        await farewell.waitFor();
        assert.equal(await world.count(), 0);
        assert.equal(await picker.locator('option').filter({hasText: /Savage Lands|Rhinar/}).count(), 0);
        await page.goto(localOrigin + path);
        await world.waitFor();
        assert.equal(await farewell.count(), 0);
        const activeRegionalSave = {...run, act: 'savage_lands', actArrival: true, travel: [],
            world: {location: 'savage_lands', completed: []}, route: [['rogue001', 'rogue004'], ['rhinar']]};
        await loadRun(page, activeRegionalSave, localOrigin, '?pack-disabled');
        await page.getByText('This run is paused until Content Pack 1 is enabled.', {exact: true}).waitFor();
        assert.deepEqual(await page.evaluate(key => JSON.parse(localStorage.getItem(key)), saveKey), activeRegionalSave);
        await page.goto(localOrigin + path);
        await page.getByRole('button', {name: 'Continue to map'}).waitFor();

        await loadRun(page, null, localOrigin, '?pack-disabled');
        await page.getByRole('heading', {name: 'Choose a hero'}).waitFor();
        assert.equal(await page.getByRole('button', {name: 'Kano', exact: true}).count(), 0);
        assert.equal(await page.getByRole('button', {name: 'Dash', exact: true}).count(), 0);
        for (const packRun of [kanoRun, dashRun]) {
            await loadRun(page, packRun, localOrigin, '?pack-disabled');
            await page.getByText('This run is paused until Content Pack 1 is enabled.', {exact: true}).waitFor();
            assert.deepEqual(await page.evaluate(key => JSON.parse(localStorage.getItem(key)), saveKey), packRun);
            await page.goto(localOrigin + path);
            await page.locator('button.fab-run-map-marker').first().waitFor();
        }
        console.log(`${name}: hover, keyboard and touch previews passed, along with campaign layout and choices`);
    } finally {
        await browser.close();
    }
}
