// P-73 — the game-over detector in NextTurn.php is one-shot (window._gameOverShown). Undo of a finished game must
// re-arm it, or the NEXT ending never raises the overlay. Runs the SHIPPED block (sliced out of NextTurn.php by its
// own comments, never a copy) against a stub window/document. Pure logic, no layout: not browser-engine sensitive.
//   node DevTools/ui-harness/gameover-undo-rearm.mjs      (exit 0 = all pass)
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const src = fs.readFileSync(path.join(root, 'NextTurn.php'), 'utf8');
const a = src.indexOf('// Game-over detection: check for GAMEOVER_WINNER');
const b = src.indexOf("if (typeof UpdateVersionDropdown === 'function'", a);
if (a < 0 || b < 0) { console.error('FAIL: could not slice the detector out of NextTurn.php'); process.exit(2); }
const block = src.slice(a, b);

function makeEnv() {
  const els = new Map(); let shown = 0;
  const env = {
    window: { DecisionQueueVariablesData: '{}', _gameOverShown: false, _swuEndGamePollTimer: null },
    document: { getElementById: id => els.get(id) || null },
    ShowGameOver() { shown++; els.set('game-over-overlay', { parentNode: { removeChild: () => els.delete('game-over-overlay') } }); },
    playerID: 1, viewerCanAct: true, clearInterval() {},
    get shown() { return shown; }, hasOverlay: () => els.has('game-over-overlay'),
  };
  env.step = vars => {
    env.window.DecisionQueueVariablesData = vars;
    new Function('window', 'document', 'ShowGameOver', 'playerID', 'viewerCanAct', 'clearInterval', 'BuildMacroGameStatsHtml', block)
      (env.window, env.document, env.ShowGameOver, env.playerID, env.viewerCanAct, env.clearInterval, undefined);
  };
  return env;
}
let fail = 0;
const check = (name, ok) => { console.log((ok ? 'PASS ' : 'FAIL ') + name); if (!ok) fail++; };

{ const e = makeEnv();
  e.step('{"GAMEOVER_WINNER":"1"}');
  check('first win raises the overlay', e.shown === 1 && e.hasOverlay() && e.window._gameOverShown === true);
  e.step('{"GAMEOVER_WINNER":"1"}');
  check('a repeat poll of the same ending does not raise it twice', e.shown === 1);
  e.step('{"SWU_ACTION_ID":"37"}');
  check('Undo (winner gone) removes the overlay and re-arms the flag', !e.hasOverlay() && e.window._gameOverShown === false);
  e.step('{"GAMEOVER_WINNER":"1"}');
  check('the SECOND win raises the overlay again (P-73)', e.shown === 2 && e.hasOverlay());
}
{ const e = makeEnv();
  e.step('{"GAMEOVER_WINNER":"1"}');
  e.step('not json');
  check('a malformed poll does not dismiss a real result', e.hasOverlay() && e.window._gameOverShown === true);
  e.step('null');
  check('a null payload does not dismiss a real result', e.hasOverlay() && e.window._gameOverShown === true);
}
{ const e = makeEnv();
  e.step('{"GAMEOVER_WINNER":"-1"}');
  check('a draw (-1) still raises the overlay', e.shown === 1);
}
process.exit(fail ? 1 : 0);
