// "Save deck" checkbox on the Waiting Room's "Join with this deck" flow (SWUSim, signed-in joiner), Chromium + Firefox + WebKit,
// desktop + phone. Host = claudebot3 (private Twin Suns room); joiner = claudebot4 opening the invite unseated.
// SavedDecks.php is intercepted so the check reads WHAT the page would save and WHEN (after the join), and so the refusal
// path ("only a link can be saved") can be exercised without a deck-site round trip. JoinQueue is REAL.
// Usage: node swusim-waitingroom-save-deck-xbrowser.mjs [baseURL]   ENGINES=...   SHOTS_DIR=...
import { chromium, firefox, webkit } from 'playwright';
import { execSync } from 'node:child_process';
import fs from 'node:fs';

const BASE = process.argv[2] || 'http://localhost:3400/TCGEngine/';
const ALL = { chromium, firefox, webkit };
const ENGINES = Object.entries(ALL).filter(([n]) => !process.env.ENGINES || process.env.ENGINES.split(',').includes(n));
const SHOTS = process.env.SHOTS_DIR || '/tmp/swusim-wr-save-deck';
fs.mkdirSync(SHOTS, { recursive: true });
const DECK = fs.readFileSync(new URL('../../SWUSim/DevTools/tests/fixtures/twinsuns_deck.json', import.meta.url), 'utf8').trim();
const DECK_AT = fs.readFileSync(new URL('../../SWUSim/DevTools/tests/fixtures/premier_deck.txt', import.meta.url), 'utf8').trim();   // 1v1 Always Two Eternal (the fixture plays ASH_248, banned in Premier)
const SAVED_LINK = 'https://swudb.com/deck/UIFIXTURESAVEBOX';

const sql = (q) => execSync(`docker exec -i otmtcge-swusim-mysql-server-1 sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" swusim -N'`,
  { input: q, stdio: ['pipe', 'pipe', 'ignore'] }).toString();
const fixtureUp = () => sql(`REPLACE INTO favoritedeck (decklink, usersId, name, hero, baseId, format)
  VALUES ('${SAVED_LINK}', 9, 'UI Fixture Save Box', 'SOR_005', 'SOR_027', 'premier');`);
const fixtureDown = () => sql(`DELETE FROM favoritedeck WHERE usersId = 9 AND decklink = '${SAVED_LINK}';`);

let allOk = true;
const results = [];
const ok = (e, n, cond, extra = '') => { if (!cond) allOk = false; results.push([e, n, !!cond, extra]); };
const report = () => { for (const [e, n, pass, extra] of results) console.log(`${pass ? 'PASS' : 'FAIL'}  ${e.padEnd(16)} ${n}${extra ? '  — ' + extra : ''}`); };
setTimeout(() => { console.log('WATCHDOG: timed out'); report(); try { fixtureDown(); } catch (e) {} process.exit(9); }, 600000).unref();

async function postForm(path, params, cookie = '') {
  const r = await fetch(BASE + path, { method: 'POST', body: new URLSearchParams(params), headers: cookie ? { Cookie: cookie } : {}, redirect: 'manual' });
  const text = await r.text();
  let json = null; try { json = JSON.parse(text); } catch (e) {}
  return { json, cookie: (r.headers.get('set-cookie') || '').split(';')[0] };
}
const login = async (user) => (await postForm('AccountFiles/AttemptPasswordLogin.php', { submit: '1', userID: user, password: 'pass' })).cookie;
async function privateRoom(cookie, format = 'twinsuns', deck = DECK) {
  const host = (await postForm('APIs/Lobbies/JoinQueue.php',
    { rootName: 'SWUSim', createPrivate: '1', format, deckLink: deck, queueType: 'bo1', preconstructedDeck: '', game_type: '' }, cookie)).json;
  if (!host || !host.success) throw new Error('room create failed: ' + JSON.stringify(host));
  return { lobbyID: host.lobbyID, invite: host.inviteCode };
}
// Opens the invite UNSEATED as the joiner. `saveReply` is what the intercepted SavedDecks.php answers.
async function openRoom(browser, room, cookie, viewport, saveReply) {
  const ctx = await browser.newContext({ viewport });
  const [name, value] = cookie.split('=');
  await ctx.addCookies([{ name, value, url: new URL(BASE).origin }]);
  const page = await ctx.newPage();
  const saves = [];
  const order = [];
  await page.route('**/SWUSim/SavedDecks.php', (route) => { saves.push(route.request().postData()); order.push('save');
    route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(saveReply) }); });
  page.on('response', (r) => { if (r.url().includes('/APIs/Lobbies/JoinQueue.php')) order.push('join'); });
  await page.goto(`${BASE}SharedUI/WaitingRoom.php?invite=${encodeURIComponent(room.invite)}`, { waitUntil: 'domcontentloaded' });
  await page.waitForSelector('#wr-deck-btn', { state: 'visible', timeout: 15000 });
  await page.waitForTimeout(1500);
  return { ctx, page, saves, order };
}

fixtureUp();
try {
  const hostCookie = await login('claudebot3');
  const joinCookie = await login('claudebot4');
  for (const [eng, launcher] of ENGINES) {
    const browser = await launcher.launch();
    for (const [vpName, viewport] of [['desktop', { width: 1400, height: 950 }], ['phone', { width: 390, height: 844 }]]) {
      const tag = `${eng}/${vpName}`;

      // A. checked + a pasted deck → joins, THEN saves exactly that deck
      let room = await privateRoom(hostCookie);
      let o = await openRoom(browser, room, joinCookie, viewport, { success: true, decklink: 'x' });
      let r = await o.page.evaluate(() => {
        const w = document.getElementById('wr-save-wrap'), cb = document.getElementById('wr-save-deck'), b = document.getElementById('wr-deck-btn');
        if (!w || !cb) return { present: false };
        const wb = w.getBoundingClientRect(), pb = document.getElementById('wr-deck').getBoundingClientRect();
        return { present: true, visible: wb.width > 0 && wb.height > 0, checked: cb.checked, label: w.textContent.trim(),
                 inside: wb.left >= pb.left - 1 && wb.right <= pb.right + 1, noHScroll: document.documentElement.scrollWidth <= window.innerWidth + 1,
                 below: wb.top >= document.getElementById('wr-deck-input').getBoundingClientRect().bottom - 1 };
      });
      ok(tag, 'checkbox present, visible, unchecked by default', r.present && r.visible && r.checked === false, JSON.stringify(r));
      ok(tag, 'checkbox sits inside the deck panel, below the input, no horizontal scroll', r.inside && r.below && r.noHScroll, JSON.stringify(r));
      await o.page.fill('#wr-deck-input', DECK);
      await o.page.check('#wr-save-deck');
      await o.page.screenshot({ path: `${SHOTS}/${eng}-${vpName}-checked.png` });
      await o.page.click('#wr-deck-btn');
      await o.page.waitForFunction(() => /Saved to your decks|Not saved/.test(document.getElementById('wr-deck-msg').textContent), null, { timeout: 15000 }).catch(() => {});
      ok(tag, 'checked: one save, carrying the pasted deck', o.saves.length === 1 && new URLSearchParams(o.saves[0]).get('action') === 'save' && new URLSearchParams(o.saves[0]).get('deckInput') === DECK, `${o.saves.length} save(s)`);
      ok(tag, 'the save happens AFTER the join', o.order.join(',') === 'join,save', o.order.join(','));
      ok(tag, 'a confirmation is shown and the box clears', /Saved to your decks/.test(await o.page.textContent('#wr-deck-msg')) && !(await o.page.isChecked('#wr-save-deck')));
      ok(tag, 'the player is seated', (await o.page.textContent('#wr-deck-btn')).trim() === 'Change deck');
      await o.page.screenshot({ path: `${SHOTS}/${eng}-${vpName}-saved.png` });
      await o.ctx.close();

      // B. unchecked → joins, never saves
      room = await privateRoom(hostCookie);
      o = await openRoom(browser, room, joinCookie, viewport, { success: true });
      await o.page.fill('#wr-deck-input', DECK);
      await o.page.click('#wr-deck-btn');
      await o.page.waitForFunction(() => document.getElementById('wr-deck-btn').textContent.trim() === 'Change deck', null, { timeout: 15000 }).catch(() => {});
      await o.page.waitForTimeout(500);
      ok(tag, 'unchecked: joins and saves nothing', o.saves.length === 0 && (await o.page.textContent('#wr-deck-btn')).trim() === 'Change deck', `${o.saves.length} save(s)`);
      await o.ctx.close();

      // C. the server refuses (a pasted list is not a link) → the join STILL happened, and the page says why
      room = await privateRoom(hostCookie);
      o = await openRoom(browser, room, joinCookie, viewport, { success: false, error: 'not_a_link' });
      await o.page.fill('#wr-deck-input', DECK);
      await o.page.check('#wr-save-deck');
      await o.page.click('#wr-deck-btn');
      await o.page.waitForFunction(() => /Not saved|Saved to your decks/.test(document.getElementById('wr-deck-msg').textContent), null, { timeout: 15000 }).catch(() => {});
      await o.page.waitForFunction(() => document.getElementById('wr-deck-btn').textContent.trim() === 'Change deck', null, { timeout: 15000 }).catch(() => {});   // the poll that seats us lands after the refusal
      const msg = await o.page.textContent('#wr-deck-msg');
      ok(tag, 'refused save: still seated, message explains', (await o.page.textContent('#wr-deck-btn')).trim() === 'Change deck' && /Not saved: only deck links can be saved/.test(msg), msg);
      await o.page.screenshot({ path: `${SHOTS}/${eng}-${vpName}-refused.png` });
      await o.ctx.close();

      // D. a deck picked from the saved library is already saved → the box is hidden, and a ticked box cannot save it
      room = await privateRoom(hostCookie);
      o = await openRoom(browser, room, joinCookie, viewport, { success: true });
      await o.page.check('#wr-save-deck');
      const picked = await o.page.evaluate((link) => {
        const sel = [...document.querySelectorAll('#wr-deck-library .dl-select')].find((s) => !s.getAttribute('data-source'));
        if (!sel) return false;
        const i = [...sel.options].findIndex((x) => (x.getAttribute('data-queue-input') || x.getAttribute('data-id')) === link);
        if (i < 1) return false;
        sel.selectedIndex = i; sel.dispatchEvent(new Event('change', { bubbles: true })); return true;
      }, SAVED_LINK);
      await o.page.waitForTimeout(200);
      const hidden = await o.page.evaluate(() => getComputedStyle(document.getElementById('wr-save-wrap')).display === 'none');
      ok(tag, 'library deck picked: the box is hidden', picked && hidden, `picked=${picked} hidden=${hidden}`);
      await o.page.click('#wr-deck-btn');
      await o.page.waitForTimeout(1500);
      ok(tag, 'library deck picked: joining saves nothing', o.saves.length === 0, `${o.saves.length} save(s)`);
      await o.ctx.close();

      // E. 1v1 Always Two: the SECOND deck box (visible once seated) has its own checkbox, saving that deck after it is accepted
      room = await privateRoom(hostCookie, 'at1v1-eternal', DECK_AT);
      o = await openRoom(browser, room, joinCookie, viewport, { success: true });
      await o.page.fill('#wr-deck-input', DECK_AT);
      await o.page.click('#wr-deck-btn');
      await o.page.waitForSelector('#wr-deck2', { state: 'visible', timeout: 15000 }).catch(() => {});
      const two = await o.page.evaluate(() => {
        const w = document.getElementById('wr-save-wrap2'), cb = document.getElementById('wr-save-deck2'), box = document.getElementById('wr-deck2');
        if (!w || !cb) return { present: false };
        const wb = w.getBoundingClientRect(), bb = box.getBoundingClientRect();
        return { present: true, visible: wb.width > 0, checked: cb.checked, label: w.textContent.trim(), inside: wb.left >= bb.left - 1 && wb.right <= bb.right + 1,
                 below: wb.top >= document.getElementById('wr-deck2-input').getBoundingClientRect().bottom - 1, noHScroll: document.documentElement.scrollWidth <= window.innerWidth + 1 };
      });
      ok(tag, 'always-two: second-deck checkbox present, visible, unchecked, laid out', two.present && two.visible && !two.checked && two.inside && two.below && two.noHScroll, JSON.stringify(two));
      o.saves.length = 0;
      await o.page.fill('#wr-deck2-input', DECK_AT);
      await o.page.screenshot({ path: `${SHOTS}/${eng}-${vpName}-second-unchecked.png` });
      await o.page.click('#wr-deck2-btn');
      await o.page.waitForFunction(() => /accepted|rejected/.test(document.getElementById('wr-deck2-msg').textContent), null, { timeout: 15000 }).catch(() => {});
      await o.page.waitForTimeout(500);
      ok(tag, 'always-two: second deck unchecked saves nothing', o.saves.length === 0, `${o.saves.length} save(s); ${await o.page.textContent('#wr-deck2-msg')}`);
      await o.page.check('#wr-save-deck2');
      await o.page.click('#wr-deck2-btn');
      await o.page.waitForFunction(() => /Saved to your decks|Not saved/.test(document.getElementById('wr-deck2-msg').textContent), null, { timeout: 15000 }).catch(() => {});
      ok(tag, 'always-two: second deck checked saves that deck once', o.saves.length === 1 && new URLSearchParams(o.saves[0]).get('deckInput') === DECK_AT, `${o.saves.length} save(s)`);
      ok(tag, 'always-two: the message is on the second box and the box clears', /Second deck accepted\. Saved to your decks/.test(await o.page.textContent('#wr-deck2-msg')) && !(await o.page.isChecked('#wr-save-deck2')), await o.page.textContent('#wr-deck2-msg'));
      ok(tag, 'always-two: the FIRST deck box is untouched', !(await o.page.isChecked('#wr-save-deck')));
      await o.page.screenshot({ path: `${SHOTS}/${eng}-${vpName}-second-saved.png` });
      await o.ctx.close();
    }
    await browser.close();
  }
} finally {
  fixtureDown();
}
report();
console.log(allOk ? 'ALL PASS' : 'SOME FAILED');
process.exit(allOk ? 0 : 1);
