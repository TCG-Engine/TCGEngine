// Run from the repo root with Playwright browsers installed. ENGINES selects a subset.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { join, resolve } from 'node:path';
import { chromium, firefox, webkit } from 'playwright';

const root = process.cwd();
const origin = 'https://fab-board.test';
const engines = { chromium, firefox, webkit };
const fixture = roguelike => `<!doctype html><html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><body>
${execFileSync('php', ['-r', `
    function FaBGetState() { return ${roguelike ? "['roguelikeRun' => 'fixture']" : '[]'}; }
    require 'FaBSim/Roguelike/Rules.php';
    require 'FaBSim/Custom/GameLayout.php';
`], { encoding: 'utf8' })}
<script src="/FaBSim/Custom/CombatChainUI.js"></script>
<script src="/FaBSim/Custom/GameUI.js"></script>
</body></html>`;
const pages = { '/duel': fixture(false), '/roguelike': fixture(true) };

async function seedBoard(page) {
    await page.evaluate(() => {
        // Supply typical zone cards and exercise the production chain renderer and panel controls.
        window.createCardHTML = (zone, _zoneName, folder, size, [card], index) =>
            `<span data-mzid="${zone}-${index}"><img src="${folder}/${card}.webp" width="${size}" height="${size}" alt=""></span>`;
        const cards = (zone, ids, size = 82) => ids.map((id, index) =>
            window.createCardHTML(zone, '', './FaBSim/concat', size, [id], index)).join('');
        for (const [zone, ids] of Object.entries({ myHand: ['ronin_renegade_red', 'blaze_headlong_red', 'rise_from_the_ashes_red', 'phoenix_flame_red'],
            theirHero: ['rogue018'], myHero: ['fai'], myDeck: ['head_jab_red'], myWeapons: ['searing_emberblade'] })) {
            document.getElementById(zone).innerHTML = cards(zone, ids);
        }
        document.getElementById('myDeck').firstElementChild.insertAdjacentHTML('beforeend', '<span class="counter-bubble">12</span>');
        window.PopulateZone = (zone, card, size) => cards(zone, card.split('<|>'), size);
        window.myArenaData = 'rogue603';
        window.myHealthData = 15;
        window.theirHealthData = 5;
        window.FaBRefreshLifeTotals();
        document.getElementById('myActionPointsSlot').innerHTML = '<button class="widget-button-pass">Pass</button>';
        window.GameStateData = JSON.stringify({ combatOpen: true, chainLink: 1, combatStep: 'REACTION', attacker: 2, defender: 1 });
        window.theirCombatChainData = 'evergreen_red 0 {"Role":"ATTACK","Controller":2,"ChainLink":1,"CombatTotals":{"attack":8,"blocks":{"1":1}}}';
        window.myCombatChainData = 'ironrot_plate 0 {"Role":"DEFENSE","Controller":1,"ChainLink":1}';
        window.RenderFaBMultiplayer('', 0, [], 82, 1);
    });
    await page.locator('#fab-upf-chain-panel').waitFor();
}

const box = (page, selector) => page.locator(selector).first().boundingBox();
const centerX = bounds => bounds.x + bounds.width / 2;

for (const name of (process.env.ENGINES || 'chromium,firefox,webkit').split(',')) {
    const executablePath = name === 'chromium' ? process.env.CHROMIUM_EXECUTABLE : undefined;
    const browser = await engines[name].launch({ executablePath });
    try {
        const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
        const respond = route => {
            const path = new URL(route.request().url()).pathname;
            return pages[path] ? route.fulfill({ contentType: 'text/html', body: pages[path] })
                : route.fulfill({ path: resolve(root, path.slice(1)) });
        };
        await page.route(`${origin}/**`, respond);
        await page.goto(`${origin}/roguelike`);
        await seedBoard(page);
        for (const count of [0, 1, 2, 0]) {
            await page.evaluate(n => {
                window.theirHeroData = 'rogue044 0 ' + JSON.stringify({Counters: n ? {RUBBLE:n} : []});
                window.RenderFaBMultiplayer('', 0, [], 82, 1);
            }, count);
            const badge = page.locator('#theirHeroSlot .fab-rubble');
            assert.ok(await badge.isVisible());
            assert.equal(await badge.textContent(), `Rubble ${count}/3`);
        }
        for (const [charge, label] of ['Resting', 'Hit to stop', 'Interrupted', 'Charge +3'].entries()) {
            await page.evaluate(n => {
                window.theirHeroData = 'rogue040 0 ' + JSON.stringify({Counters: {CHARGE: n}});
                window.FaBRefreshOptionalCounters();
            }, charge);
            assert.equal(await page.locator('#theirHeroSlot .fab-rubble').textContent(), label);
        }
        for (const [id, turn, label] of [['rogue033', 5, 'Dusk 5/6'], ['rogue034', 6, 'Dusk −1']]) {
            await page.evaluate(([id, turn]) => {
                window.theirHeroData = id + ' 0 ' + JSON.stringify({Counters: {DUSK: turn}});
                window.FaBRefreshOptionalCounters();
            }, [id, turn]);
            assert.equal(await page.locator('#theirHeroSlot .fab-rubble').textContent(), label);
        }
        await page.evaluate(() => {
            window.theirHeroData = 'rogue018 0 {}';
            window.FaBRefreshOptionalCounters();
        });
        assert.equal(await page.locator('.fab-rubble').count(), 0);
        await page.evaluate(() => {
            window.SubmitInput = (mode, payload) => { window.removedBlock = [mode, payload]; };
            window.GameStateData = JSON.stringify({combatOpen: true, chainLink: 1, combatStep: 'DEFEND',
                window: 'DEFEND_DECLARE', attacker: 2, defender: 1, roguelikeBlockDraft: {cards: {9: {}}}});
            window.myCombatChainData = 'ironrot_plate 0 {"Role":"DEFENSE","Controller":1,"ChainLink":1,"UniqueID":9}';
            window.RenderFaBMultiplayer('', 0, [], 82, 1);
            window.keepBlockButton = document.querySelector('.fab-remove-block');
            window.RenderFaBMultiplayer('', 0, [], 82, 1);
        });
        assert.equal(await page.evaluate(() => window.keepBlockButton === document.querySelector('.fab-remove-block')), true);
        await page.getByRole('button', {name: 'Remove block with ironrot_plate'}).click();
        assert.deepEqual(await page.evaluate(() => window.removedBlock), [10002, '&cardID=myCombatChain-0!FSM']);
        await seedBoard(page);
        await page.setViewportSize({width: 390, height: 665});
        assert.equal(await page.locator('#myHand').evaluate(hand => {
            const cards = [...hand.children];
            hand.append(...cards.slice(0, 3).map(card => card.cloneNode(true)));
            const fits = hand.scrollWidth <= hand.clientWidth;
            hand.replaceChildren(...cards);
            return fits;
        }), true, 'seven cards should fit before scrolling on a phone');
        let previousChainCard = 0;
        for (const [width, height] of [[1200, 820], [1440, 900], [1698, 927], [2560, 1440], [3440, 1440]]) {
            await page.setViewportSize({ width, height });
            const chain = await box(page, '#fab-upf-chain-panel');
            const board = await box(page, '#fab-duel-layout');
            const background = await box(page, '.fab-board');
            const player = await box(page, '#myHero img');
            const opponent = await box(page, '#theirHero img');
            const chainCard = await box(page, '.fab-chain-art img');
            assert.ok(Math.abs(centerX(chain) - width / 2) < 2, `${name} ${width}: chain should center`);
            assert.ok(opponent.y + opponent.height < chain.y && chain.y + chain.height < player.y,
                `${name} ${width}: heroes clear of chain ${JSON.stringify({ opponent, chain, player })}`);
            assert.ok(Math.abs(centerX(board) - width / 2) < 2 && board.width <= 1920);
            assert.ok(Math.abs(background.width - width) < 2);
            assert.ok(chainCard.width >= 96 && chainCard.width >= previousChainCard);
            previousChainCard = chainCard.width;
            for (const rect of await page.locator('#myHand img, #myActionPointsSlot button, #myDeck img').evaluateAll(items =>
                items.map(item => item.getBoundingClientRect().toJSON()))) {
                assert.ok(rect.left >= 0 && rect.right <= width && rect.top >= 0 && rect.bottom <= height,
                    `${name} ${width}: local hand and controls must stay inside the screen`);
            }
            if (process.env.SHOTS_DIR && width === 1698) {
                await page.screenshot({ path: join(process.env.SHOTS_DIR, `fab-roguelike-board-${name}.png`) });
            }
        }
        const panel = page.locator('#fab-upf-chain-panel');
        await panel.locator('header').press('ArrowLeft');
        const moved = await panel.boundingBox();
        assert.ok(centerX(moved) < 1720);
        await page.reload();
        await seedBoard(page);
        assert.ok(Math.abs((await panel.boundingBox()).x - moved.x) < 1, 'panel remembers manual position');
        await page.setViewportSize({ width: 800, height: 700 });
        await page.waitForFunction(() => {
            const {left, right} = document.getElementById('fab-upf-chain-panel').getBoundingClientRect();
            return left >= 7 && right <= innerWidth - 7;
        });

        await page.setViewportSize({width: 1440, height: 900});
        await page.evaluate(() => {
            window.StackData = 'zap_blue';
            window.RenderFaBMultiplayer('', 0, [], 82, 1);
        });
        const stackToggle = page.getByRole('button', {name: 'Stack 1', exact: true});
        const stackPanel = page.getByRole('region', {name: 'Active layers'});
        const stackToggleBox = await stackToggle.boundingBox();
        await stackToggle.click();
        assert.equal(await panel.isVisible(), false);
        const initialStack = await stackPanel.boundingBox();
        assert.ok(initialStack.width < 320 && initialStack.height < 170, 'one layer should use a compact panel');
        for (const windowPanel of [stackPanel, panel]) {
            assert.deepEqual(await windowPanel.evaluate(el => {
                const style = getComputedStyle(el);
                return [style.backgroundColor, getComputedStyle(el.querySelector('header')).backgroundColor, style.overflow];
            }), ['rgb(28, 25, 22)', 'rgb(41, 35, 29)', 'hidden']);
        }
        const stackHeader = stackPanel.locator('header');
        const grip = await stackHeader.boundingBox();
        await page.mouse.move(grip.x + 12, grip.y + grip.height / 2);
        await page.mouse.down();
        await page.mouse.move(grip.x + 76, grip.y + grip.height / 2 + 34, {steps: 4});
        await page.mouse.up();
        const movedStack = await stackPanel.boundingBox();
        assert.ok(Math.abs(movedStack.x - initialStack.x - 64) < 1);
        assert.ok(Math.abs(movedStack.y - initialStack.y - 34) < 1);
        await stackToggle.click();
        assert.equal(await stackPanel.isVisible(), false);
        assert.deepEqual(await stackToggle.boundingBox(), stackToggleBox);
        await stackToggle.click();
        assert.deepEqual(await stackPanel.boundingBox(), movedStack);
        await stackToggle.press('ArrowDown');
        assert.equal(await stackHeader.evaluate(header => header === document.activeElement), true);
        await stackHeader.press('Escape');
        assert.equal(await stackPanel.isVisible(), false);
        assert.equal(await stackToggle.evaluate(button => button === document.activeElement), true);
        await page.reload();
        await seedBoard(page);
        await page.locator('#fabLayersToggle').click();
        const savedStack = await stackPanel.boundingBox();
        assert.ok(Math.abs(savedStack.x - movedStack.x) < 1 && Math.abs(savedStack.y - movedStack.y) < 1);
        await page.locator('#fabLayersToggle').click();
        await page.setViewportSize({width: 800, height: 700});

        const hand = page.locator('#myHand');
        await hand.evaluate(hand => {
            const card = hand.firstElementChild;
            hand.replaceChildren(...Array.from({length: 17}, () => card.cloneNode(true)));
        });
        assert.ok(await hand.evaluate(hand => hand.scrollWidth > hand.clientWidth && hand.scrollLeft === 0));
        await hand.locator('img').last().scrollIntoViewIfNeeded();
        const [lastCard, handArea] = await Promise.all([hand.locator('img').last().boundingBox(), hand.boundingBox()]);
        assert.ok(lastCard.x >= handArea.x - 1 && lastCard.x + lastCard.width <= handArea.x + handArea.width + 1);
        assert.ok(lastCard.y + lastCard.height <= 700);

        await page.evaluate(() => localStorage.clear());
        await page.setViewportSize({ width: 2560, height: 1440 });
        await page.goto(`${origin}/duel`);
        await seedBoard(page);
        assert.equal((await box(page, '.fab-chain-art img')).width, 92);
        assert.equal((await box(page, '#fab-duel-layout')).width, 2560);

        await page.addScriptTag({ url: `${origin}/Core/UILibraries20261031.js` });
        await page.evaluate(() => {
            const viewer = document.createElement('input');
            viewer.id = 'playerID'; viewer.type = 'hidden'; viewer.value = '2';
            document.body.append(viewer);
            window.myTempData = 'wounding_blow_red 0 -<|>zap_blue 0 -';
            window.GetZoneData = () => ({ Visibility: 'Self', DisplayMode: 'All' });
            window.GetZoneWidgets = () => ({});
            window.RenderCardHTML = card => `<img src="/FaBSim/concat/${card}.webp" alt="${card}">`;
            window.SubmitInput = (mode, params) => { window.choice = [mode, new URLSearchParams(params.slice(1)).get('cardID')]; };
            window.SelectionMode = {};
            window.CheckAndShowDecisionQueue([{ Type: 'MZCHOOSE', Param: 'p2Temp-0&p2Temp-1', Tooltip: 'Banish_card_from_hand' }]);
        });
        const popup = page.locator('#mzchoose-popup');
        await popup.getByText('Banish card from hand', { exact: true }).waitFor();
        assert.equal(await popup.locator('.mzchoose-popup-card').count(), 2);
        await popup.getByRole('img', { name: 'zap_blue' }).click();
        assert.deepEqual(await page.evaluate(() => window.choice), ['DECISION', 'p2Temp-1']);
        const boardBeforePrompt = await box(page, '#fab-duel-layout');
        await page.evaluate(() => {
            window.myArsenalData = 'electrify_red 0 {"FaceDown":1}';
            window.theirArsenalData = 'CardBack 0 -';
            window.myPitchData = 'zap_blue 0 -<|>head_jab_red 0 -';
            window.myHandData = 'zap_blue 0 {"SelectionMetadata":"var(--fab-action-pitch)"}';
            window.RenderFaBMultiplayer('', 0, [], 82, 2);
        });
        assert.equal(await page.locator('#myPitch > [data-mzid]').count(), 2);
        assert.equal(await page.locator('#fab-pitch-prompt').isVisible(), true);
        assert.deepEqual(await box(page, '#fab-duel-layout'), boardBeforePrompt, 'pitch prompt shifted the board');
        const concealed = page.locator('#myArsenal .fab-facedown-arsenal');
        assert.equal(await concealed.count(), 1);
        assert.match(await concealed.evaluate(card => getComputedStyle(card, '::after').backgroundImage), /CardBack\.webp/);
        await concealed.focus();
        assert.equal(await concealed.evaluate(card => getComputedStyle(card, '::after').content), 'none');
        assert.equal(await page.locator('#theirArsenal .fab-facedown-arsenal').count(), 0);
        await page.evaluate(() => {
            window.myHandData = '';
            window.myArsenalData = '';
            window.myPitchData = '';
            window.RenderFaBMultiplayer('', 0, [], 82, 2);
        });
        assert.equal(await page.locator('#fab-pitch-prompt').isVisible(), false);
        assert.deepEqual(await box(page, '#fab-duel-layout'), boardBeforePrompt, 'clearing the pitch prompt shifted the board');
        for (const [zone, card, tooltip] of [
            ['Temp', 'phoenix_flame_red', 'Find_Phoenix_Flame'],
            ['Weapons', 'dawnblade', 'Sword_may_attack_an_additional_time'],
            ['CombatChain', 'hatchet_of_mind', 'Empower_weapon']
        ]) {
            await page.evaluate(({zone, card, tooltip}) => {
                window['my' + zone + 'Data'] = card + ' 0 -';
                window.CheckAndShowDecisionQueue([{Type: 'MZCHOOSE', Param: 'p2' + zone + '-0', Tooltip: tooltip}]);
            }, {zone, card, tooltip});
            await popup.getByRole('img', {name: card}).click();
            assert.deepEqual(await page.evaluate(() => window.choice), ['DECISION', 'p2' + zone + '-0']);
        }
        await page.evaluate(() => {
            window.TCGSettings = {get: () => true};
            window.myTempData = 'phoenix_flame_red 0 -';
            window.choice = null;
            window.CheckAndShowDecisionQueue([{Type: 'MZMAYCHOOSE', Param: 'p2Temp-0', Tooltip: 'Find_Phoenix_Flame'}]);
        });
        await popup.getByRole('button', {name: 'Pass', exact: true}).click();
        assert.deepEqual(await page.evaluate(() => window.choice), ['DECISION', 'PASS']);
        await page.evaluate(() => {
            window.myHandData = 'sink_below_red 0 -';
            window.choice = null;
            window.CheckAndShowDecisionQueue([{Type: 'MZMAYCHOOSE', Param: 'p2Hand-0', Tooltip: 'Put_a_card_on_the_bottom_of_your_deck'}]);
        });
        assert.deepEqual(await box(page, '#fab-duel-layout'), boardBeforePrompt, 'inline card choice shifted the board');
        await page.locator('#fab-selection-prompt').getByRole('button', {name: 'Pass', exact: true}).click();
        assert.deepEqual(await page.evaluate(() => window.choice), ['DECISION', 'PASS']);

        await page.addStyleTag({url: `${origin}/SharedUI/css/button.css`});
        await page.addScriptTag({url: `${origin}/Core/MZRearrangePopup.js`});
        await page.evaluate(() => {
            window.assetImageFolder = './FaBSim/concat';
            window.ShowMZRearrangePopup('Bottom=pummel_red,pummel_yellow', 'Order pitched cards on the bottom of your deck', 0);
        });
        const rearrange = page.locator('.mzrearrange-modal');
        const pitchWidth = await rearrange.evaluate(el => el.offsetWidth);
        assert.ok(pitchWidth < 700, 'an end-of-turn pitch pile should fit its contents');
        assert.equal(await rearrange.locator('.mzrearrange-card').count(), 2);
        await page.evaluate(() => window.HideMZRearrangePopup());
        await rearrange.waitFor({state: 'detached'});
        await page.evaluate(() => {
            window.ShowMZRearrangePopup('Bottom=' + Array(12).fill('zap_blue').join(','), 'Arrange the cards', 0);
        });
        const largeWidth = await rearrange.evaluate(el => el.offsetWidth);
        assert.ok(largeWidth > pitchWidth && largeWidth <= 1080, 'a larger pile should grow to the viewport cap');
        await page.evaluate(() => window.HideMZRearrangePopup());
        await rearrange.waitFor({state: 'detached'});
        await page.evaluate(() => {
            window.ShowMZRearrangePopup('Top=zap_blue;Bottom=', 'Arrange the cards', 0,
                (result, index) => { window.rearranged = [result, index]; });
        });
        const piles = await rearrange.locator('.mzrearrange-pile').evaluateAll(items =>
            items.map(item => [item.offsetLeft, item.offsetTop]));
        assert.ok(piles[0][0] < piles[1][0] && piles[0][1] === piles[1][1], 'two piles should fit side by side');
        const confirm = rearrange.getByRole('button', {name: 'Confirm', exact: true});
        const reset = rearrange.getByRole('button', {name: 'Reset', exact: true});
        assert.equal(await rearrange.evaluate(el => getComputedStyle(el).backgroundColor), 'rgb(28, 25, 22)');
        assert.equal(await reset.evaluate(el => getComputedStyle(el).backgroundColor), 'rgb(41, 45, 48)');
        assert.equal(await confirm.evaluate(el => getComputedStyle(el).backgroundColor), 'rgb(184, 149, 82)');
        await rearrange.getByRole('button', {name: 'Minimize rearrange popup'}).click();
        assert.deepEqual(await rearrange.evaluate(el => {
            const style = getComputedStyle(el);
            return [style.overflowX, style.overflowY, style.borderTopLeftRadius];
        }), ['hidden', 'hidden', '999px']);
        assert.equal(await rearrange.locator('.mzrearrange-body').isVisible(), false);
        await page.setViewportSize({width: 320, height: 665});
        await page.waitForFunction(() => {
            const {left, right} = document.querySelector('.mzrearrange-modal').getBoundingClientRect();
            return left >= 0 && right <= innerWidth;
        });
        await rearrange.getByRole('button', {name: 'Expand rearrange popup'}).click();
        assert.equal(await rearrange.evaluate(el => getComputedStyle(el).overflowY), 'auto');
        await reset.click();
        await confirm.click();
        assert.deepEqual(await page.evaluate(() => window.rearranged), ['Top=zap_blue;Bottom=', 0]);
        await rearrange.waitFor({state: 'detached'});
        await page.setViewportSize({width: 1440, height: 900});
        const sharedRearrange = await page.evaluate(() => {
            const table = document.getElementById('fab-table');
            table.removeAttribute('id');
            try {
                window.ShowMZRearrangePopup('Bottom=pummel_red,pummel_yellow', 'Order pitched cards on the bottom of your deck', 0);
                const modal = document.querySelector('.mzrearrange-modal');
                const expandedWidth = modal.offsetWidth;
                modal.querySelector('.mzrearrange-minimize-btn').click();
                const style = getComputedStyle(modal);
                return {expandedWidth, overflow: style.overflow, background: style.backgroundImage};
            } finally {
                window.HideMZRearrangePopup();
                table.id = 'fab-table';
            }
        });
        assert.ok(sharedRearrange.expandedWidth < 700, 'the shared popup should fit small piles without the FaBSim theme');
        assert.equal(sharedRearrange.overflow, 'visible');
        assert.match(sharedRearrange.background, /rgb\(26, 42, 58\)/);

        const phone = await browser.newPage({viewport: {width: 375, height: 665}, hasTouch: true});
        await phone.route(`${origin}/**`, respond);
        await phone.goto(`${origin}/roguelike`);
        await seedBoard(phone);
        const phoneBoard = await box(phone, '#fab-duel-layout');
        const phonePitch = phone.locator('#fab-pitch-prompt');
        await phonePitch.evaluate(prompt => { prompt.hidden = false; });
        assert.equal(await phonePitch.isVisible(), true);
        assert.deepEqual(await box(phone, '#fab-duel-layout'), phoneBoard, 'pitch prompt shifted the mobile board');
        await phonePitch.evaluate(prompt => { prompt.hidden = true; });
        await phone.evaluate(() => {
            const cards = (zone, ids) => ids.map((card, index) =>
                window.createCardHTML(zone, '', './FaBSim/concat', 64, [card], index)).join('');
            const weapons = document.getElementById('myWeapons');
            weapons.style.display = 'flex';
            weapons.innerHTML = cards('myWeapons', ['spiders_bite', 'orbitoclast']);
            for (const [zone, card] of Object.entries({myDeck: 'head_jab_red', myPitch: 'head_jab_blue',
                myGraveyard: 'sink_below_red', myBanish: 'malign_red'})) {
                document.getElementById(zone).innerHTML = cards(zone, [card]);
            }
            document.getElementById('myDeck').firstElementChild.insertAdjacentHTML('beforeend', '<span class="counter-bubble">12</span>');
            for (const card of document.querySelectorAll('#myHand > [data-mzid]')) {
                card.style.cssText = 'position:relative;margin:1px';
                const art = card.firstElementChild;
                art.style.border = '1px solid transparent';
                const link = document.createElement('a');
                link.style.cssText = 'position:relative;display:inline-block';
                card.append(link);
                link.append(art);
            }
            const chat = document.createElement('div');
            chat.id = 'chatWidget';
            chat.style.position = 'fixed';
            chat.innerHTML = '<button id="chatToggleBtn" aria-expanded="false" aria-label="Chat"></button>';
            document.body.append(chat);
            document.getElementById('fab-upf-chain-panel').hidden = true;
            document.getElementById('fabCombatToggle').setAttribute('aria-expanded', 'false');
            window.tappedZones = [];
            window.SubmitInput = (mode, value) => { window.undo = [mode, value]; };
            document.getElementById('fab-duel-layout').addEventListener('click', event => {
                const card = event.target.closest('[data-mzid]');
                if (card) window.tappedZones.push(card.dataset.mzid);
            });
        });
        for (const [width, height] of [[320, 568], [375, 665], [430, 760]]) {
            await phone.setViewportSize({width, height});
            const toolbar = phone.locator('#fab-table-tools');
            const menu = phone.getByRole('button', {name: 'Table menu'});
            assert.ok((await toolbar.boundingBox()).height <= 54, 'phone toolbar should fit on one row');
            const boardBefore = await box(phone, '#fab-duel-layout');
            await menu.tap();
            assert.equal(await phone.getByRole('button', {name: 'Report Bug'}).isVisible(), true);
            assert.deepEqual(await box(phone, '#fab-duel-layout'), boardBefore, 'opening the menu should not resize the board');
            await phone.getByRole('button', {name: 'Undo last action'}).tap();
            assert.deepEqual(await phone.evaluate(() => window.undo), [10004, '']);
            assert.equal(await menu.getAttribute('aria-expanded'), 'false');
            const chainToggle = phone.getByRole('button', {name: /Combat chain/});
            const chainToggleBox = await chainToggle.boundingBox();
            await chainToggle.tap();
            await phone.locator('#fab-upf-chain-panel').waitFor();
            assert.equal(await menu.getAttribute('aria-expanded'), 'false');
            await chainToggle.tap();
            assert.equal(await phone.locator('#fab-upf-chain-panel').isVisible(), false);
            assert.deepEqual(await chainToggle.boundingBox(), chainToggleBox);
            const mobileStackToggle = phone.locator('#fabLayersToggle');
            const mobileToggleBox = await mobileStackToggle.boundingBox();
            await mobileStackToggle.tap();
            const mobileStack = phone.getByRole('region', {name: 'Active layers'});
            const mobileStackBox = await mobileStack.boundingBox();
            assert.ok(mobileStackBox.x >= 7 && mobileStackBox.x + mobileStackBox.width <= width - 7);
            await mobileStackToggle.tap();
            assert.equal(await mobileStack.isVisible(), false);
            assert.deepEqual(await mobileStackToggle.boundingBox(), mobileToggleBox);
            const weapons = phone.locator('#myWeapons img');
            await weapons.first().tap();
            await weapons.last().tap();
            await phone.locator('#myDeck img').tap();
            assert.deepEqual(await phone.evaluate(() => window.tappedZones.slice(-3)), ['myWeapons-0', 'myWeapons-1', 'myDeck-0']);
            const hand = phone.locator('#myHand');
            assert.equal(await hand.evaluate(el => el.scrollWidth <= el.clientWidth), true, `four cards should fit at ${width}px`);
            await hand.evaluate(el => {
                const widget = document.createElement('span');
                widget.className = 'widget-buttons';
                widget.style.cssText = 'position:absolute;top:0;left:50%;width:100px;visibility:hidden;pointer-events:none';
                el.lastElementChild.append(widget);
            });
            assert.equal(await hand.evaluate(el => {
                el.scrollLeft = 50;
                return getComputedStyle(el).overflowX === 'clip' && el.scrollLeft === 0;
            }), true, 'hidden card widgets should not introduce a hand scrollbar');
            const firstCard = await hand.locator('img').first().boundingBox();
            assert.ok(firstCard.width >= (width === 320 ? 68 : 82), 'hand cards should use the available width');
            const handBounds = await hand.boundingBox();
            for (const id of ['#myBanishSlot', '#myEquipmentSlot', '#chatWidget']) {
                const bounds = await box(phone, id);
                assert.ok(bounds.y + bounds.height <= handBounds.y, `${id} must clear the hand`);
            }
            // FanHand hides the source cards and forwards taps from the visible fan.
            await phone.locator('#fab-fan-stage .fab-fan-card').nth(3).tap();
            assert.equal(await phone.evaluate(() => window.tappedZones.at(-1)), 'myHand-3');
            await hand.locator('.widget-buttons').evaluate(el => el.remove());
            if (width === 375 && process.env.SHOTS_DIR) {
                await phone.screenshot({path: join(process.env.SHOTS_DIR, `fab-roguelike-phone-${name}.png`)});
            }
        }
        const enlargedHand = phone.locator('#myHand');
        await enlargedHand.evaluate(el => {
            for (let index = 4; index < 10; index++) {
                const card = el.firstElementChild.cloneNode(true);
                card.dataset.mzid = 'myHand-' + index;
                el.append(card);
            }
        });
        assert.ok(await enlargedHand.evaluate(el => el.scrollWidth > el.clientWidth), 'a large hand should still scroll');
        // The center of a ten-card fan overlaps its neighbors. Tap the exposed right edge.
        const outerCard = phone.locator('#fab-fan-stage .fab-fan-card').nth(9);
        await outerCard.waitFor();
        await outerCard.tap({position: await outerCard.evaluate(el => ({x: el.clientWidth - 6, y: 18}))});
        assert.equal(await phone.evaluate(() => window.tappedZones.at(-1)), 'myHand-9');
        for (const [testPage, widths] of [[phone, [320, 430]], [page, [1024, 2560]]]) {
            await testPage.evaluate(() => {
                const cardHTML = (zone, card, index) =>
                    `<span data-mzid="${zone}-${index}"><img src="/FaBSim/concat/${card}.webp" width="64" height="64" alt=""></span>`;
                document.getElementById('myWeapons').innerHTML = cardHTML('myWeapons', 'titans_fist', 0);
                document.getElementById('myEquipment').innerHTML =
                    ['CardBack', 'ironrot_plate', 'crown_of_dominion', 'ironrot_legs'].map((card, index) =>
                        cardHTML('myEquipment', card, index)).join('');
                window.myEquipmentData = 'CardBack 0 {"CardID":"steelbraid_buckler"}';
                window.FaBArrangeEquipment('myEquipment');
            });
            for (const width of widths) {
                await testPage.setViewportSize({width, height: width < 500 ? 760 : 900});
                const helm = await box(testPage, '#myEquipment [data-equipment-slot="head"] img');
                const shield = await box(testPage, '#myEquipment [data-equipment-slot="off-hand"] img');
                assert.ok(helm.x + helm.width <= shield.x, `${name} ${width}: helm overlaps shield`);
                const target = testPage.locator('#myEquipment [data-equipment-slot="off-hand"] img');
                await target.click({trial: true});
            }
        }
        await phone.close();
        console.log(`${name}: mobile toolbar and weapon taps, board scaling, and card pickers passed`);
    } finally {
        await browser.close();
    }
}
