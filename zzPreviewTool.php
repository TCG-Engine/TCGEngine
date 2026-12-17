<?php
require_once __DIR__ . '/SharedUI/Render/AssetVersion.php';   // _VersionAsset() — ?v=<filemtime> cache busting
// Mock (preview) card builder — LOCAL DEV ONLY.
//
// CardMocks.php is tracked source, so this page only makes sense where its output can be reviewed
// as a diff and committed. Import a preview card, review/correct every field, preview the art,
// then write the entry. Reprints get an Overrides.php mapping instead of a mock card.
//
//   http://localhost:3400/TCGEngine/zzPreviewTool.php?rootName=SWUSim
//
// See docs/superpowers/specs/2026-07-29-swusim-mock-card-builder-design.md
error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', 1);

require_once __DIR__ . '/SWUSim/Mod/DevGate.php';
require_once __DIR__ . '/SWUSim/DevTools/PreviewImport.php';
require_once __DIR__ . '/AppCore/SWU/MockCardWriter.php';
require_once __DIR__ . '/AppCore/SWU/MockArt.php';   // framing + ingest of uploaded renders, MOB1 numbering
require_once __DIR__ . '/SWUSim/GeneratedCode/GeneratedCardDictionaries.php';
require_once __DIR__ . '/AppCore/SWU/Overrides.php';

function preview_tool_404(): void {
    http_response_code(404);
    echo "Not found";
    exit;
}

$rootName = $_GET['rootName'] ?? $_POST['rootName'] ?? '';
if ($rootName !== 'SWUSim') preview_tool_404();
if (!function_exists('SWUIsLocalDevRequest') || !SWUIsLocalDevRequest()) preview_tool_404();

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// Normalize the editable form payload back into a mock entry: comma lists become arrays, blank
// numerics drop out entirely (so the dictionaries hold null rather than 0), checkbox becomes bool.
function preview_tool_clean_mock(array $mock): array {
    foreach (['aspect', 'trait', 'leaderUnitTrait'] as $listField) {
        if (isset($mock[$listField]) && is_string($mock[$listField])) {
            $mock[$listField] = array_values(array_filter(array_map('trim', explode(',', $mock[$listField]))));
        }
    }
    foreach (['cost', 'power', 'hp', 'upgradePower', 'upgradeHp'] as $intField) {
        if (!isset($mock[$intField]) || $mock[$intField] === '' || $mock[$intField] === null) {
            unset($mock[$intField]);
            continue;
        }
        $mock[$intField] = intval($mock[$intField]);
    }
    $mock['unique'] = !empty($mock['unique']) && $mock['unique'] !== 'false';
    // Uploaded art (the From image flow): there is no URL to download, and the framing used is kept so the card can be re-framed later from the
    // kept original. Anything else in imageSource is dropped.
    if (($mock['imageSource'] ?? '') === 'upload') {
        $mock['imageUrl'] = ''; $mock['imageUrlBack'] = '';
        if (isset($mock['frame']) && is_array($mock['frame'])) {
            $fr = [];
            foreach (['zoom', 'offsetX', 'offsetY', 'backZoom', 'backOffsetX', 'backOffsetY'] as $k) if (isset($mock['frame'][$k]) && is_numeric($mock['frame'][$k])) $fr[$k] = 0 + $mock['frame'][$k];
            $mock['frame'] = $fr;
        } else unset($mock['frame']);
    } else { unset($mock['imageSource'], $mock['frame']); }
    return $mock;
}

// Path to a PHP **CLI** binary. PHP_BINARY is EMPTY under apache2handler (and points at php-fpm
// under FPM), so using it directly makes exec() fail with 127 — resolve a real CLI binary instead.
function preview_tool_php_cli(): string {
    if (PHP_BINARY !== '' && is_executable(PHP_BINARY) && php_sapi_name() === 'cli') return PHP_BINARY;
    $out = []; $code = 0;
    exec('command -v php 2>/dev/null', $out, $code);
    if ($code === 0 && !empty($out[0]) && is_executable(trim($out[0]))) return trim($out[0]);
    foreach (['/usr/local/bin/php', '/usr/bin/php'] as $candidate) {
        if (is_executable($candidate)) return $candidate;
    }
    return '';
}

// Delete a mock's art. The mock_ prefix is what makes this safe: it can never match official art.
function preview_tool_delete_art(string $cardID): array {
    $removed = [];
    $targets = [['WebpImages', 'webp'], ['concat', 'webp'], ['crops', 'png']];
    foreach ($targets as [$dir, $ext]) {
        foreach ([$cardID, $cardID . '_back'] as $stem) {
            $suffix = ($dir === 'crops') ? '_cropped' : '';
            $f = __DIR__ . '/SWUSim/' . $dir . '/mock_' . $stem . $suffix . '.' . $ext;
            if (file_exists($f) && @unlink($f)) $removed[] = basename($f);
        }
    }
    // The shared art corpus (AppCore/SWU/Images) is where the pipeline actually writes, and the kept ORIGINAL of an upload lives beside it.
    $img = __DIR__ . '/AppCore/SWU/Images/';
    foreach ($targets as [$dir, $ext]) {
        foreach ([$cardID, $cardID . '_back'] as $stem) {
            $f = $img . $dir . '/mock_' . $stem . (($dir === 'crops') ? '_cropped' : '') . '.' . $ext;
            if (file_exists($f) && @unlink($f)) $removed[] = basename($f);
        }
    }
    foreach ([$cardID, $cardID . '_back'] as $stem) {
        foreach ((array)glob($img . 'MockUploads/' . $stem . '.*') as $f) { if (@unlink($f)) $removed[] = 'MockUploads/' . basename($f); }
    }
    return $removed;
}

// ── JSON endpoints ────────────────────────────────────────────────────────────
if ($action !== '') {
    header('Content-Type: application/json');

    if ($action === 'import') {
        $parsed = SWUPreviewParseLink((string)($_POST['link'] ?? ''));
        if ($parsed === null) {
            echo json_encode(['ok' => false, 'error' => 'Could not read a SET/number from that link.']);
            exit;
        }
        $rec = SWUPreviewFetchCard($parsed['set'], $parsed['number']);
        if ($rec === null || ($rec['cardName'] ?? '') === '') {
            echo json_encode(['ok' => false, 'error' => 'No data for ' . $parsed['set'] . '/' . $parsed['number']
                . ' — it may not be previewed yet.']);
            exit;
        }
        $cardID = $parsed['set'] . '_' . $parsed['number'];
        $class  = SWUPreviewClassify($rec);
        echo json_encode([
            'ok' => true,
            'cardID' => $cardID,
            'kind' => $class['kind'],
            'canonical' => $class['canonical'],
            'canonicalKnown' => $class['canonical'] !== null && IsSWUCardID($class['canonical']),
            'name' => (string)($rec['cardName'] ?? ''),
            'mock' => SWUPreviewToMock($rec),
            'alreadyMocked' => isset(SWULoadMockCards()[$cardID]),
            'alreadyOverridden' => CardIDOverride($cardID) !== $cardID,
            'alreadyOfficial' => IsSWUCardID($cardID) && !isset(SWULoadMockCards()[$cardID]),
        ]);
        exit;
    }

    // The next free MOB1_NNN (or any set's next number) for the From image flow.
    if ($action === 'nextnumber') {
        $set = strtoupper(trim((string)($_POST['set'] ?? $_GET['set'] ?? '')));
        if (!preg_match('/^[A-Z][A-Z0-9]{1,4}$/', $set)) { echo json_encode(['ok' => false, 'error' => 'Not a set code.']); exit; }
        echo json_encode(['ok' => true, 'set' => $set, 'cardID' => $set . '_' . SWUMockNextNumber($set)]);
        exit;
    }

    // Frame + ingest an uploaded render (multipart: cardID, kind, zoom/offsetX/offsetY, front file; leaders also a back file + backZoom/...).
    if ($action === 'upload') {
        $cardID = (string)($_POST['cardID'] ?? '');
        $kind = (string)($_POST['kind'] ?? '');
        $faces = [['front', $kind, '', false]];
        if ($kind === 'Leader' && !empty($_FILES['back']['tmp_name'])) $faces[] = ['back', 'LeaderBack', 'back', true];
        $files = [];
        foreach ($faces as [$field, $faceKind, $pfx, $isBack]) {
            $f = $_FILES[$field] ?? null;
            if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
                echo json_encode(['ok' => false, 'error' => 'No ' . $field . ' image was uploaded.']); exit;
            }
            $g = fn(string $k) => $_POST[$pfx === '' ? $k : $pfx . ucfirst($k)] ?? ($k === 'zoom' ? 1 : 0);
            $r = SWUMockIngestUpload($cardID, $faceKind, $f['tmp_name'], ['zoom' => floatval($g('zoom')), 'offsetX' => floatval($g('offsetX')), 'offsetY' => floatval($g('offsetY'))], $isBack);
            if (empty($r['ok'])) { echo json_encode(['ok' => false, 'error' => $r['error']]); exit; }
            $files = array_merge($files, array_map('basename', $r['files']));
        }
        echo json_encode(['ok' => true, 'files' => $files]);
        exit;
    }

    if ($action === 'create') {
        $cardID = (string)($_POST['cardID'] ?? '');
        $mock = json_decode((string)($_POST['mock'] ?? ''), true);
        if (!is_array($mock)) { echo json_encode(['ok' => false, 'error' => 'Malformed card data.']); exit; }
        $mock = preview_tool_clean_mock($mock);
        // Scenario-only customs (MOB1) never print a rarity the generator could mistake for an official one: default to Special.
        if (SWUIsScenarioOnlyCard($cardID) && trim((string)($mock['rarity'] ?? '')) === '') $mock['rarity'] = 'Special';
        $ok = SWUWriteMockCard($cardID, $mock);
        echo json_encode($ok
            ? ['ok' => true, 'message' => $cardID . ' written to CardMocks.php. Regenerate to make it playable.']
            : ['ok' => false, 'error' => 'Write failed — check that ' . $cardID
                . ' is a valid SET_NNN id and CardMocks.php is writable.']);
        exit;
    }

    if ($action === 'override') {
        $cardID    = (string)($_POST['cardID'] ?? '');
        $canonical = (string)($_POST['canonical'] ?? '');
        $name      = (string)($_POST['name'] ?? '');
        if ($cardID === '' || $canonical === '') {
            echo json_encode(['ok' => false, 'error' => 'Missing card id or canonical id.']);
            exit;
        }
        // Never map onto a printing the dictionaries don't know — that would silently produce a
        // deck-import target with no card behind it.
        if (!IsSWUCardID($canonical)) {
            echo json_encode(['ok' => false, 'error' => $canonical
                . ' is not a known CardID — regenerate the dictionaries first.']);
            exit;
        }
        $ok = SWUWriteReprintOverride($cardID, $canonical, $name);
        echo json_encode($ok
            ? ['ok' => true, 'message' => $cardID . ' -> ' . $canonical . ' added to Overrides.php.']
            : ['ok' => false, 'error' => 'Not written — the mapping already exists, or Overrides.php '
                . 'has an unexpected shape.']);
        exit;
    }

    if ($action === 'list') {
        $rows = [];
        foreach (SWULoadMockCards() as $cardID => $m) {
            $rows[] = [
                'cardID' => $cardID,
                'title'  => (string)($m['title'] ?? ''),
                'type'   => (string)($m['type'] ?? ''),
                'set'    => (string)($m['set'] ?? ''),
                // Official data present for this ID means the mock is inert and removable. The
                // generator reports the same thing in its log on every run.
                'superseded' => SWUMockIsSuperseded($cardID),
            ];
        }
        echo json_encode(['ok' => true, 'rows' => $rows]);
        exit;
    }

    if ($action === 'edit') {
        $cardID = (string)($_POST['cardID'] ?? $_GET['cardID'] ?? '');
        $entries = SWULoadMockCards();
        if (!isset($entries[$cardID])) {
            echo json_encode(['ok' => false, 'error' => 'No mock for ' . $cardID]);
            exit;
        }
        echo json_encode([
            'ok' => true, 'cardID' => $cardID, 'kind' => 'new', 'canonical' => null,
            'canonicalKnown' => false,
            'name' => (string)($entries[$cardID]['title'] ?? ''),
            'mock' => $entries[$cardID],
            'alreadyMocked' => true, 'alreadyOverridden' => false, 'alreadyOfficial' => false,
        ]);
        exit;
    }

    if ($action === 'delete') {
        $cardID = (string)($_POST['cardID'] ?? '');
        if (!SWUIsMockCardID($cardID)) { echo json_encode(['ok' => false, 'error' => 'Not a valid SET_NNN card id.']); exit; }
        $ok = SWUDeleteMockCard($cardID);
        // The art goes whether or not there is an ENTRY: an upload that was never saved leaves art and a kept original behind, and those
        // must be removable from the page too (the mock_ prefix makes this unable to touch official art).
        $art = preview_tool_delete_art($cardID);
        echo json_encode(($ok || count($art) > 0)
            ? ['ok' => true, 'message' => $cardID . ($ok ? ' removed' : ' had no entry — its art was removed')
                . (count($art) > 0 ? ' (' . count($art) . ' art file(s) deleted)' : '')
                . '. Regenerate to drop it from the dictionaries.']
            : ['ok' => false, 'error' => 'No mock entry or art for ' . $cardID]);
        exit;
    }

    if ($action === 'setlist') {
        $set = strtoupper((string)($_POST['set'] ?? $_GET['set'] ?? ''));
        if ($set === '') { echo json_encode(['ok' => false, 'error' => 'No set given.']); exit; }
        $mocked = SWULoadMockCards();
        $rows = [];
        foreach (SWUPreviewFetchSetList($set) as $p) {
            $cardID = $set . '_' . SWUPreviewPadNumber($set, (string)$p['cardNumber']);
            if (isset($mocked[$cardID]))                 $state = 'mocked';
            elseif (CardIDOverride($cardID) !== $cardID) $state = 'overridden';
            elseif (IsSWUCardID($cardID))                $state = 'official';
            else                                         $state = 'todo';
            $rows[] = ['cardID' => $cardID, 'name' => $p['cardName'], 'state' => $state];
        }
        echo json_encode(['ok' => true, 'rows' => $rows, 'count' => count($rows)]);
        exit;
    }

    if ($action === 'regen') {
        // The generators run as CLI CHILD processes, which have no browser session — so their own
        // CheckLoggedInUserMod() can only pass via DEVENV=true. Authorise HERE, in the web request that
        // does carry the session (an approved moderator, or local dev), and hand that authority to the
        // children explicitly. Without this the dictionary step printed "You must be logged in", exited
        // 0, and the tool reported success on any container started without the .dev.yml overlay.
        require_once __DIR__ . '/AccountFiles/AccountSessionAPI.php';
        $authErr = CheckLoggedInUserMod();
        if ($authErr !== '') {
            echo json_encode(['ok' => false, 'error' => $authErr]);
            exit;
        }
        // The same chain zzSWUSimRefresh.php orchestrates: dictionaries -> keywords. Ability stubs
        // are written by the dictionary generator itself.
        $php  = preview_tool_php_cli();
        if ($php === '') {
            echo json_encode(['ok' => false, 'error' => 'No PHP CLI binary found — run the '
                . 'generators from a shell instead.']);
            exit;
        }
        $root = __DIR__;
        $steps = [
            'dictionaries' => escapeshellarg($php) . ' -d xdebug.mode=off '
                . escapeshellarg($root . '/zzCardCodeGenerator.php') . ' rootName=SWUSim',
            'keywords'     => escapeshellarg($php) . ' -d xdebug.mode=off '
                . escapeshellarg($root . '/Data/ProcessKeywordsSWU.php'),
        ];
        // A generator that refuses prints {"error":…} and still exits 0, so the exit code alone is not
        // a result: also require each step's own completion marker.
        $doneMarkers = ['dictionaries' => 'Generator complete', 'keywords' => 'TOTAL'];
        $log = [];
        foreach ($steps as $label => $cmd) {
            $out = []; $code = 0;
            exec('cd ' . escapeshellarg($root) . ' && DEVENV=true ' . $cmd . ' 2>&1', $out, $code);
            $log[] = '=== ' . $label . ' (exit ' . $code . ') ===';
            $log[] = implode("\n", array_slice($out, -20));
            $finished = strpos(implode("\n", $out), $doneMarkers[$label]) !== false;
            if ($code !== 0 || !$finished) {
                echo json_encode(['ok' => false, 'error' => 'Step "' . $label . '" failed.',
                                  'log' => implode("\n", $log)]);
                exit;
            }
        }
        echo json_encode(['ok' => true, 'message' => 'Regenerated — mocks are now playable.',
                          'log' => implode("\n", $log)]);
        exit;
    }

    echo json_encode(['ok' => false, 'error' => 'Unknown action: ' . $action]);
    exit;
}

$existing = SWULoadMockCards();
?>
<!doctype html>
<html><head><meta charset="utf-8"><title>SWUSim Preview Card Tool</title>
<script src="<?php echo _VersionAsset('/TCGEngine/Core/StyledDialog.js'); ?>"></script>
<script src="<?php echo _VersionAsset('/TCGEngine/DevTools/mock-reader/framing.js'); ?>"></script>
<style>
  body { font-family: system-ui, sans-serif; margin: 0; background: #1e1e1e; color: #ddd; }
  header { padding: 12px 20px; background: #252526; border-bottom: 1px solid #3c3c3c;
           display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
  main { display: flex; gap: 20px; padding: 20px; align-items: flex-start; }
  #form { flex: 1 1 auto; min-width: 0; max-width: 760px; }
  #side { flex: 0 0 440px; min-width: 0; }
  #art img { width: 100%; max-width: 260px; display: block; border-radius: 8px; margin-bottom: 10px; background: #111; }
  label { display: block; margin: 10px 0 3px; font-size: 12px; color: #9cdcfe; }
  input[type=text], textarea { width: 100%; box-sizing: border-box; padding: 6px;
    background: #333; color: #eee; border: 1px solid #555; border-radius: 4px; font: inherit; }
  textarea { min-height: 66px; resize: vertical; }
  button { padding: 8px 14px; background: #0e639c; color: #fff; border: 0; border-radius: 4px;
    cursor: pointer; font: inherit; }
  button.secondary { background: #444; }
  .row { display: flex; gap: 10px; }
  .row > div { flex: 1; min-width: 0; }
  .status { padding: 10px; border-radius: 4px; margin: 12px 0; display: none; }
  .status.ok { background: #1e3a1e; color: #b5e8b5; display: block; }
  .status.err { background: #4a1e1e; color: #f0b5b5; display: block; }
  .badge { padding: 2px 8px; border-radius: 10px; font-size: 12px; background: #444; }
  .badge.reprint { background: #6a4a12; }
  .badge.todo { background: #1e3a5a; }
  .badge.mocked { background: #1e3a1e; }
  fieldset { border: 1px solid #3c3c3c; border-radius: 6px; margin-top: 16px; }
  legend { color: #9cdcfe; font-size: 12px; }
  table { border-collapse: collapse; width: 100%; margin-top: 10px; font-size: 14px; }
  td, th { padding: 5px 8px; border-bottom: 1px solid #333; text-align: left; }
  /* where the form's mock came from: the editor's source badge, and the art label */
  .badge.src-image { background: #1e5a2e; } .badge.src-blank { background: #6a4a12; } .badge.src-import { background: #1e3a8a; } .badge.src-saved { background: #555; }
  #srcLine { margin: 2px 0 6px; font-size: 12px; color: #aab; }
  #fromImage[data-active] { outline: 1px solid #2f8f4e; outline-offset: 6px; border-radius: 4px; }
  .artlabel { font-size: 12px; color: #9cdcfe; margin-bottom: 4px; }
  /* confidence marks from the reader (From image): amber under 0.8, red under 0.5; editing a field clears its mark */
  [data-conf="low"] { border-color: #e8a317 !important; box-shadow: 0 0 0 1px #e8a317; }
  [data-conf="bad"] { border-color: #e5484d !important; box-shadow: 0 0 0 1px #e5484d; }
  #readNotes ul { margin: 4px 0 0 18px; padding: 0; } #readNotes button { padding: 3px 9px; font-size: 12px; margin-left: 6px; }
  pre { white-space: pre-wrap; background: #111; padding: 12px; border-radius: 6px;
        max-height: 340px; overflow: auto; font-size: 12px; }
</style></head><body>
<header>
  <strong>SWUSim Preview Card Tool</strong>
  <span class="badge"><?= count($existing) ?> mock(s) defined</span>
  <button class="secondary" onclick="loadList()">Existing mocks</button>
  <input type="text" id="setcode" placeholder="HMW" style="width:74px">
  <button class="secondary" onclick="loadSetList()">List previewed cards</button>
  <!-- Filters the LAST pull client-side (the rows are already in hand), so toggling never refetches. -->
  <label style="font-size:12px; display:inline-flex; align-items:center; gap:4px; cursor:pointer"
         title="Show only cards with no mock entry and no CardIDOverride — i.e. nothing represents them yet">
    <input type="checkbox" id="needsEntryOnly" onchange="onNeedsEntryToggle()"> Needs Entry only</label>
  <button onclick="doRegen()">Regenerate</button>
</header>
<main>
  <div id="form">
    <!-- From image: upload your own full card render, frame it on the official canvas (drag / zoom / guides), then read it and fix the form.
         The framing editor is DevTools/mock-reader/framing.js; its guides are DevTools/mock-reader/zones.json (the reader's own zones). -->
    <details id="fromImage" open style="margin-bottom:18px">
      <summary style="cursor:pointer;color:#9cdcfe;font-size:13px">From image &mdash; upload your own render</summary>
      <div style="margin-top:8px;font-size:12px;color:#9aa">Pick the card kind, choose the image and frame it on the guides in the panel on the right, then set the id here and press Read image.</div>
      <div class="row" style="margin-top:14px;align-items:flex-end">
        <div style="flex:0 0 84px"><label>Set</label><input type="text" id="fiSet" value="MOB1" maxlength="5"></div>
        <div style="flex:0 0 96px"><label>Number</label><input type="text" id="fiNum" placeholder="001" maxlength="3"></div>
        <div style="flex:0 0 auto"><button type="button" class="secondary" id="fiNext" title="The next free number for this set (art files reserve numbers too)">Next free</button></div>
        <div style="flex:1 1 auto"><label>Reader helper</label><input type="text" id="readerUrl" value="http://127.0.0.1:5810" title="Start it on your Mac: python3 DevTools/mock-reader/serve.py"></div>
      </div>
      <div class="row" style="margin-top:10px">
        <div style="flex:0 0 auto"><button type="button" id="readImage">Read image</button></div>
        <div style="flex:0 0 auto"><button type="button" class="secondary" id="blankCard" title="Skip the reader and type everything yourself">Blank form</button></div>
      </div>
      <div id="fiState" style="margin-top:8px;font-size:12px;color:#9aa">Nothing loaded from this panel yet.</div>
      <div id="readNotes" style="margin-top:10px;font-size:12px;color:#e8c36a"></div>
    </details>
    <label>Preview card link</label>
    <div class="row">
      <div><input type="text" id="link" placeholder="https://swudb.com/card/HMW/004"
                  onkeydown="if(event.key==='Enter')doImport()"></div>
      <div style="flex:0 0 auto"><button onclick="doImport()">Import</button></div>
    </div>
    <div id="status" class="status"></div>
    <div id="editor"></div>
  </div>
  <div id="side">
    <div id="art"></div>
    <!-- The framing editor (DevTools/mock-reader/framing.js) lives here, under the import preview. -->
    <div id="frameCol" style="margin-top:14px">
      <div style="font-size:12px;color:#9cdcfe;margin-bottom:6px">Frame your upload</div>
      <div id="feMount"></div>
      <div id="feBackWrap" style="display:none;margin-top:14px">
        <div style="font-size:12px;color:#9cdcfe;margin-bottom:4px">Leader back (the deployed unit side)</div>
        <div id="feBackMount"></div>
      </div>
    </div>
  </div>
</main>
<script>
var current = null;

// From image: the framing editor(s). The zone guides are the reader's own zones.json — one table, two consumers.
(function () {
  fetch(new URL('DevTools/mock-reader/zones.json', location.href)).then(function (r) { return r.json(); }).then(function (zones) {
    window.mockFE = new MockFraming.FramingEditor(document.getElementById('feMount'), zones);
    window.mockFEBack = new MockFraming.FramingEditor(document.getElementById('feBackMount'), zones, { lockKind: 'LeaderBack' });
    var showBack = function () { document.getElementById('feBackWrap').style.display = window.mockFE.kind === 'Leader' ? '' : 'none'; };
    document.getElementById('feMount').addEventListener('framing', showBack);
    showBack();
  }).catch(function (e) { document.getElementById('feMount').textContent = 'The framing editor could not load: ' + e; });
})();

function show(msg, ok) {
  var el = document.getElementById('status');
  el.className = 'status ' + (ok ? 'ok' : 'err');
  el.textContent = msg;
}

function esc(s) { return String(s === null || s === undefined ? '' : s).replace(/[<>&"]/g, function (c) {
  return ({ '<': '&lt;', '>': '&gt;', '&': '&amp;', '"': '&quot;' })[c];
}); }

function post(action, extra) {
  var body = new FormData();
  body.append('action', action);
  body.append('rootName', 'SWUSim');
  Object.keys(extra || {}).forEach(function (k) { body.append(k, extra[k]); });
  return fetch(location.pathname + '?rootName=SWUSim', { method: 'POST', body: body })
    .then(function (r) { return r.json(); });
}

function field(key, label, value, type) {
  var v = (value === null || value === undefined) ? '' : value;
  if (type === 'textarea') {
    return '<label>' + label + '</label><textarea data-key="' + key + '">' + esc(v) + '</textarea>';
  }
  if (type === 'checkbox') {
    return '<label>' + label + '</label><input type="checkbox" data-key="' + key + '"' +
           (v ? ' checked' : '') + '>';
  }
  return '<label>' + label + '</label><input type="text" data-key="' + key + '" value="' + esc(v) + '">';
}

function renderArt(m, label) {
  var html = '';
  if (m.imageUrl) html += '<img src="' + esc(m.imageUrl) + '" alt="front">';
  if (m.imageUrlBack) html += '<img src="' + esc(m.imageUrlBack) + '" alt="back">';
  document.getElementById('art').innerHTML = (html && label ? '<div class="artlabel">' + esc(label) + '</div>' : '') + html;
}

function doImport() {
  var link = document.getElementById('link').value;
  post('import', { link: link }).then(function (d) {
    if (!d.ok) { show(d.error, false); return; }
    current = d;
    if (d.alreadyOfficial) {
      show(d.cardID + ' already exists as official data — no mock needed.', false);
      renderArt(d.mock);
      return;
    }
    if (d.kind === 'reprint') { renderReprint(d); return; }
    d.imported = true;
    renderEditor(d);
    show('Imported ' + d.cardID + (d.alreadyMocked ? ' (already mocked — Create Mock overwrites it)' : ''), true);
  }).catch(function (e) { show('Import failed: ' + e, false); });
}

function renderReprint(d) {
  var known = d.canonicalKnown;
  document.getElementById('editor').innerHTML =
    '<p><span class="badge reprint">reprint</span> ' + esc(d.cardID) + ' &mdash; ' + esc(d.name) + '</p>' +
    '<p>This is a reprint of <strong>' + esc(d.canonical) + '</strong>. The sim already plays that ' +
    'card&rsquo;s implementation, so it needs an override mapping, not a mock card.</p>' +
    (d.alreadyOverridden ? '<p><span class="badge">already overridden</span></p>' : '') +
    (known ? '' : '<p><span class="badge reprint">' + esc(d.canonical) +
      ' is not in the dictionaries — regenerate first</span></p>') +
    '<button onclick="createOverride()"' + (known ? '' : ' disabled') + '>Add override ' +
    esc(d.cardID) + ' &rarr; ' + esc(d.canonical) + '</button>';
  renderArt(d.mock);
  show('Imported ' + d.cardID + ' — classified as a reprint of ' + d.canonical, true);
}

function renderEditor(d) {
  var m = d.mock;
  // WHERE did this mock come from? An import (SWUDB link), a reader pass over your upload, a blank form for your upload, or a saved entry.
  var src = d.fromImage ? (d.read ? 'image' : 'blank') : ((d.alreadyMocked && !d.imported) ? 'saved' : 'import');
  var SRC = {
    image:  ['From your image', 'Fields read from your upload by the reader — marked ones need a look. Art: your upload (framed), saved when you press Create Mock.'],
    blank:  ['Blank — your upload', 'Typed by hand. Art: your upload (framed), saved when you press Create Mock.'],
    import: ['From SWUDB import', 'Data and art link both come from the SWUDB link you imported — the upload panel above is not used.'],
    saved:  ['Saved mock', 'An entry already in CardMocks.php — Create Mock overwrites it (its art files are left as they are).']
  }[src];
  var html = '<p><span class="badge src-' + src + '" id="srcBadge">' + SRC[0] + '</span> ' + esc(d.cardID) + '</p>' +
    '<div id="srcLine">' + esc(SRC[1]) + (src === 'import' && d.alreadyMocked ? ' A mock for this id already exists — Create Mock overwrites it.' : '') + '</div>' +
    field('title', 'Title', m.title) +
    field('subtitle', 'Subtitle', m.subtitle) +
    '<div class="row"><div>' + field('type', 'Type', m.type) + '</div>' +
    '<div>' + field('arena', 'Arena', m.arena) + '</div>' +
    '<div>' + field('rarity', 'Rarity', m.rarity) + '</div>' +
    '<div>' + field('set', 'Set', m.set) + '</div></div>' +
    '<div class="row"><div>' + field('cost', 'Cost', m.cost) + '</div>' +
    '<div>' + field('power', 'Power', m.power) + '</div>' +
    '<div>' + field('hp', 'HP', m.hp) + '</div>' +
    '<div>' + field('upgradePower', 'Upg. Power', m.upgradePower) + '</div>' +
    '<div>' + field('upgradeHp', 'Upg. HP', m.upgradeHp) + '</div></div>' +
    field('aspect', 'Aspects (comma separated)', (m.aspect || []).join(', ')) +
    field('trait', 'Traits (comma separated)', (m.trait || []).join(', ')) +
    field('text', 'Card text', m.text, 'textarea') +
    field('epicAction', 'Epic Action', m.epicAction, 'textarea') +
    field('deployText', 'Deploy text (leader unit side)', m.deployText, 'textarea') +
    field('unique', 'Unique', m.unique, 'checkbox') +
    field('imageUrl', 'Front art URL', m.imageUrl) +
    field('imageUrlBack', 'Back art URL', m.imageUrlBack);

  if (m.type === 'Leader') {
    html += '<fieldset><legend>Deployed leader-unit side &mdash; NOT in the source data, read these ' +
      'off the back art</legend>' +
      field('leaderUnitTitle', 'Leader unit title', m.leaderUnitTitle) +
      field('leaderUnitSubtitle', 'Leader unit subtitle', m.leaderUnitSubtitle) +
      field('leaderUnitTrait', 'Leader unit traits (comma separated)', (m.leaderUnitTrait || []).join(', ')) +
      field('leaderUnitArena', 'Leader unit arena (Ground | Space)', m.leaderUnitArena) +
      field('leaderUnitType', 'Leader unit type', m.leaderUnitType) +
      '</fieldset>';
  }

  html += '<p style="margin-top:16px"><button onclick="createMock()">Create Mock</button></p>';
  document.getElementById('editor').innerHTML = html;
  renderArt(m, src === 'saved' ? 'Saved mock art' : 'SWUDB art (from the link)');
  // the upload panel says whether the form below is its own
  var fi = document.getElementById('fiState'), panel = document.getElementById('fromImage');
  if (fi) {
    var mine = (src === 'image' || src === 'blank');
    fi.textContent = mine ? 'The form below is from this panel (your upload).'
                          : 'The form below is ' + (src === 'import' ? 'a SWUDB import' : 'a saved mock') + ' — Create Mock will not use this upload. Press Read image or Blank form to start from your upload instead.';
    if (mine) panel.setAttribute('data-active', ''); else panel.removeAttribute('data-active');
  }
}

function collect() {
  var out = {};
  document.querySelectorAll('#editor [data-key]').forEach(function (el) {
    out[el.getAttribute('data-key')] = (el.type === 'checkbox') ? el.checked : el.value;
  });
  return out;
}

// ── From image ──────────────────────────────────────────────────────────────────────────────────────────────────────
var KIND_TYPE = { Unit: 'Unit', PilotUnit: 'Unit', Event: 'Event', Upgrade: 'Upgrade', Token: 'Token Unit', Base: 'Base', Leader: 'Leader' };
var KIND_READER = { Unit: 'unit', PilotUnit: 'unit_pilot', Event: 'event', Upgrade: 'upgrade', Token: 'token_unit', Base: 'base', Leader: 'leader_front' };
var READER_DEFAULT = 'http://127.0.0.1:5810';

(function () {
  var u = document.getElementById('readerUrl');
  try { var saved = localStorage.getItem('mockReaderUrl'); if (saved) u.value = saved; } catch (e) {}
  u.addEventListener('change', function () { try { localStorage.setItem('mockReaderUrl', u.value); } catch (e) {} });
})();

function fiCardID() {
  var set = document.getElementById('fiSet').value.trim().toUpperCase(), num = document.getElementById('fiNum').value.trim();
  if (!/^[A-Z][A-Z0-9]{1,4}$/.test(set) || !/^\d{1,3}$/.test(num)) return null;
  return set + '_' + (set === 'TS26' ? num.padStart(2, '0') : num.padStart(3, '0'));
}

document.getElementById('fiNext').addEventListener('click', function () {
  post('nextnumber', { set: document.getElementById('fiSet').value }).then(function (d) {
    if (!d.ok) { show(d.error, false); return; }
    document.getElementById('fiNum').value = d.cardID.split('_')[1];
  }).catch(function (e) { show('Could not get a number: ' + e, false); });
});

function blankMock(kind) {
  return { title: '', subtitle: '', type: KIND_TYPE[kind] || '', arena: '', rarity: '', set: document.getElementById('fiSet').value.trim().toUpperCase(),
           cost: '', power: '', hp: '', upgradePower: '', upgradeHp: '', aspect: [], trait: [], text: '', epicAction: '', deployText: '', unique: false,
           imageUrl: '', imageUrlBack: '', leaderUnitTitle: '', leaderUnitSubtitle: '', leaderUnitTrait: [], leaderUnitArena: '', leaderUnitType: '' };
}

function showFromImage(d) {
  current = d; renderEditor(d);
  // an uploaded card has no art URL: hide those two fields
  ['imageUrl', 'imageUrlBack'].forEach(function (k) {
    var inp = document.querySelector('#editor [data-key="' + k + '"]');
    if (inp) { inp.style.display = 'none'; if (inp.previousElementSibling) inp.previousElementSibling.style.display = 'none'; }
  });
  document.getElementById('art').innerHTML = '<div class="artlabel">Your upload (framed)</div><img alt="your upload, framed" src="' + window.mockFE.getFramedPng(1) + '">';
}

document.getElementById('blankCard').addEventListener('click', function () {
  var id = fiCardID();
  if (!id) { show('Enter a set (e.g. MOB1) and a number first — or press Next free.', false); return; }
  showFromImage({ ok: true, cardID: id, mock: blankMock(window.mockFE.kind), alreadyMocked: false, fromImage: true, kind: window.mockFE.kind });
  document.getElementById('readNotes').textContent = '';
  show('Blank form for ' + id + '.', true);
});

function applyConfMarks(conf) {
  document.querySelectorAll('#editor [data-key]').forEach(function (el) {
    var k = el.getAttribute('data-key'), c = conf[k];
    var filled = el.type === 'checkbox' ? false : String(el.value).trim() !== '';
    if (c === undefined || !filled) { el.setAttribute('data-conf', 'ok'); return; }
    el.setAttribute('data-conf', c >= 0.8 ? 'ok' : (c >= 0.5 ? 'low' : 'bad'));
    el.title = 'reader confidence ' + (Math.round(c * 100) / 100);
    el.addEventListener('input', function () { el.setAttribute('data-conf', 'ok'); });   // the owner has looked at it
  });
}

function readerErrorBox(msg) { show(msg, false); }

document.getElementById('readImage').addEventListener('click', function () {
  var fe = window.mockFE;
  if (!fe || !fe.hasImage()) { show('Choose an image first.', false); return; }
  var id = fiCardID();
  if (!id) { show('Enter a set (e.g. MOB1) and a number first — or press Next free.', false); return; }
  var kind = fe.kind, payload = { kind: KIND_READER[kind], frontPng: fe.getFramedPng(2).split(',')[1] };
  if (kind === 'Leader' && window.mockFEBack.hasImage()) payload.backPng = window.mockFEBack.getFramedPng(2).split(',')[1];
  var base = (document.getElementById('readerUrl').value || READER_DEFAULT).replace(/\/+$/, '');
  show('Reading…', true);
  fetch(base + '/read', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) })
    .then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); })
    .then(function (res) {
      document.getElementById('readNotes').textContent = '';
      if (res.status !== 200) { show('The reader said: ' + ((res.body && res.body.error) || res.status) + ' — the form is yours to fill.', false); showFromImage({ ok: true, cardID: id, mock: blankMock(kind), alreadyMocked: false, fromImage: true, kind: kind }); return; }
      var r = res.body, f = r.fields, mock = blankMock(kind);
      Object.keys(f).forEach(function (k) { if (k !== 'number' && k !== 'set' && f[k] !== null && f[k] !== undefined) mock[k] = f[k]; });
      mock.set = document.getElementById('fiSet').value.trim().toUpperCase();
      showFromImage({ ok: true, cardID: id, mock: mock, alreadyMocked: false, fromImage: true, read: true, kind: kind });
      applyConfMarks(r.conf || {});
      var notes = (r.notes || []).slice();
      var html = '';
      if (f.set && f.number && (f.set + '_' + f.number) !== id) html += '<div>The footer reads <strong>' + esc(f.set + '_' + f.number) + '</strong> — only a suggestion; your id stays <strong>' + esc(id) + '</strong>.</div>';
      if (r.suggestedKind === 'unit_pilot' && kind === 'Unit') html += '<div>This looks like a pilot unit. <button type="button" id="suggestPilot">Switch to Pilot unit</button></div>';
      if (notes.length) html += '<ul>' + notes.map(function (n) { return '<li>' + esc(n) + '</li>'; }).join('') + '</ul>';
      document.getElementById('readNotes').innerHTML = html;
      var sp = document.getElementById('suggestPilot');
      if (sp) sp.addEventListener('click', function () { fe.setKind('PilotUnit'); document.getElementById('readImage').click(); });
      show('Read ' + id + ' (' + (r.layout || kind) + '). Fields the reader was unsure of are marked — check them, then Create Mock.', true);
    })
    .catch(function (e) {
      document.getElementById('readNotes').textContent = '';
      show('The reader helper is not running at ' + base + '. Start it on your Mac with:  python3 DevTools/mock-reader/serve.py  — you can still fill the form by hand.', false);
      showFromImage({ ok: true, cardID: id, mock: blankMock(kind), alreadyMocked: false, fromImage: true, kind: kind });
    });
});

// Save an image card: upload (frame + ingest the art) THEN write the entry.
function saveFromImage() {
  var fe = window.mockFE, be = window.mockFEBack, st = fe.getState(), mock = collect();
  var fd = new FormData();
  fd.append('action', 'upload'); fd.append('rootName', 'SWUSim'); fd.append('cardID', current.cardID); fd.append('kind', fe.kind);
  fd.append('zoom', st.zoom); fd.append('offsetX', st.offsetX); fd.append('offsetY', st.offsetY); fd.append('front', fe.getFile());
  var frame = { zoom: st.zoom, offsetX: st.offsetX, offsetY: st.offsetY };
  if (fe.kind === 'Leader' && be.hasImage()) {
    var bs = be.getState();
    fd.append('back', be.getFile()); fd.append('backZoom', bs.zoom); fd.append('backOffsetX', bs.offsetX); fd.append('backOffsetY', bs.offsetY);
    frame.backZoom = bs.zoom; frame.backOffsetX = bs.offsetX; frame.backOffsetY = bs.offsetY;
  }
  mock.imageSource = 'upload'; mock.imageUrl = ''; mock.imageUrlBack = ''; mock.frame = frame;
  show('Saving the art…', true);
  fetch(location.pathname + '?rootName=SWUSim', { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (up) {
    if (!up.ok) { show('The art was not saved: ' + up.error, false); return null; }
    return post('create', { cardID: current.cardID, mock: JSON.stringify(mock) }).then(function (d) {
      show(d.ok ? current.cardID + ' saved (' + (up.files || []).join(', ') + '). ' + (d.message || '') : d.error, d.ok);
    });
  }).catch(function (e) { show('Save failed: ' + e, false); });
}

function createMock() {
  if (current && current.fromImage) { saveFromImage(); return; }
  post('create', { cardID: current.cardID, mock: JSON.stringify(collect()) })
    .then(function (d) { show(d.ok ? d.message : d.error, d.ok); })
    .catch(function (e) { show('Create failed: ' + e, false); });
}

function createOverride() {
  post('override', { cardID: current.cardID, canonical: current.canonical, name: current.name })
    .then(function (d) { show(d.ok ? d.message : d.error, d.ok); })
    .catch(function (e) { show('Override failed: ' + e, false); });
}

function loadList() {
  post('list', {}).then(function (d) {
    if (!d.ok) { show(d.error, false); return; }
    if (!d.rows.length) {
      document.getElementById('editor').innerHTML = '<p>No mocks defined yet.</p>';
      return;
    }
    var html = '<h3>Mocks in CardMocks.php</h3><table><tr><th>CardID</th><th>Title</th>' +
      '<th>Type</th><th></th><th></th></tr>';
    d.rows.forEach(function (r) {
      html += '<tr><td>' + esc(r.cardID) + '</td><td>' + esc(r.title) + '</td><td>' + esc(r.type) + '</td>' +
        '<td>' + (r.superseded ? '<span class="badge reprint">superseded &mdash; safe to delete</span>' : '') + '</td>' +
        '<td><button class="secondary" onclick="editMock(\'' + esc(r.cardID) + '\')">Edit</button> ' +
        '<button class="secondary" onclick="deleteMock(\'' + esc(r.cardID) + '\')">Delete</button></td></tr>';
    });
    document.getElementById('editor').innerHTML = html + '</table>';
  });
}

function editMock(cardID) {
  post('edit', { cardID: cardID }).then(function (d) {
    if (!d.ok) { show(d.error, false); return; }
    current = d;
    renderEditor(d);
    show('Editing ' + cardID, true);
  });
}

function deleteMock(cardID) {
  StyledConfirm('Delete mock ' + cardID + ' and its mock_ art files?',
                { danger: true, confirmLabel: 'Delete' }).then(function (ok) {
    if (!ok) return;
    post('delete', { cardID: cardID }).then(function (d) {
      show(d.ok ? d.message : d.error, d.ok);
      if (d.ok) loadList();
    });
  });
}

// Last set-list pull, kept so the "Needs Entry only" checkbox can re-filter without refetching.
var setList = null;   // { set: 'HMW', rows: [...] }

// "Needs Entry" = nothing represents this card yet: no mock entry AND no CardIDOverride alias.
// 'official' deliberately still shows — a previewed card whose real data has since landed is rare on a
// live preview set, and silently hiding a whole state is worse than one extra visible row.
function setListNeedsEntry(r) {
  return r.state !== 'mocked' && r.state !== 'overridden';
}

function loadSetList() {
  var set = document.getElementById('setcode').value;
  show('Fetching ' + set + ' previewed cards…', true);
  post('setlist', { set: set }).then(function (d) {
    if (!d.ok) { setList = null; show(d.error, false); return; }
    setList = { set: set, rows: d.rows || [] };
    renderSetList();
  });
}

// Toggling the checkbox must only re-render when the set list is what's ON SCREEN. #editor is shared —
// the mock edit form and the existing-mocks table render there too — so an unguarded re-render would
// replace an in-progress edit with a stale list.
function onNeedsEntryToggle() {
  if (document.getElementById('setListPanel')) renderSetList();
}

function renderSetList() {
  if (!setList) return;                       // nothing pulled yet — the checkbox is a no-op
  var onlyNeeds = document.getElementById('needsEntryOnly').checked;
  var total = setList.rows.length;
  var rows = onlyNeeds ? setList.rows.filter(setListNeedsEntry) : setList.rows;

  var heading = onlyNeeds
    ? esc(setList.set) + ' &mdash; showing ' + rows.length + ' of ' + total + ' previewed card(s)'
    : esc(setList.set) + ' &mdash; ' + total + ' previewed card(s)';
  var html = '<div id="setListPanel"><h3>' + heading + '</h3>';

  if (rows.length === 0) {
    html += '<p>' + (onlyNeeds && total > 0
      ? 'Every previewed card in this set is already mocked or overridden.'
      : 'No previewed cards found.') + '</p>';
    document.getElementById('editor').innerHTML = html + '</div>';
  } else {
    html += '<table><tr><th>CardID</th><th>Name</th><th>State</th><th></th></tr>';
    rows.forEach(function (r) {
      html += '<tr><td>' + esc(r.cardID) + '</td><td>' + esc(r.name) + '</td>' +
        '<td><span class="badge ' + esc(r.state) + '">' + esc(r.state) + '</span></td>' +
        '<td><button class="secondary" onclick="importCard(\'' + esc(r.cardID) + '\')">Import</button></td></tr>';
    });
    document.getElementById('editor').innerHTML = html + '</table></div>';
  }
  show('Listed ' + rows.length + (onlyNeeds ? ' of ' + total : '') + ' previewed card(s) in ' + setList.set, true);
}

function importCard(cardID) {
  var parts = cardID.split('_');
  document.getElementById('link').value = parts[0] + '/' + parts[1];
  doImport();
}

function doRegen() {
  show('Regenerating — this takes a minute…', true);
  post('regen', {}).then(function (d) {
    show(d.ok ? d.message : d.error, d.ok);
    document.getElementById('editor').innerHTML = '<pre>' + esc(d.log || '') + '</pre>';
  }).catch(function (e) { show('Regen failed: ' + e, false); });
}
</script>
</body></html>
