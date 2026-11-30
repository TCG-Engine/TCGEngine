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
    require 'FaBSim/Roguelike/Content.php';
    require 'FaBSim/Custom/GameLayout.php';
`], { encoding: 'utf8' })}
<script src="/FaBSim/Custom/CombatChainUI.js"></script>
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
        window.PopulateZone = (zone, card, size) => cards(zone, [card], size);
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
    const browser = await engines[name].launch();
    try {
        const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
        await page.route(`${origin}/**`, route => {
            const path = new URL(route.request().url()).pathname;
            return pages[path] ? route.fulfill({ contentType: 'text/html', body: pages[path] })
                : route.fulfill({ path: resolve(root, path.slice(1)) });
        });
        await page.goto(`${origin}/roguelike`);
        await seedBoard(page);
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
        const clamped = await panel.boundingBox();
        assert.ok(clamped.x >= 8 && clamped.x + clamped.width <= 793);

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
        console.log(`${name}: board scaling, panel position, and Surgical Extraction prompt passed`);
    } finally {
        await browser.close();
    }
}
