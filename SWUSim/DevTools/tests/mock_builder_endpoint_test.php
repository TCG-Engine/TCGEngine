<?php
// The mock builder's server actions (zzPreviewTool.php, local dev only), over loopback like the real page: nextnumber, upload (framing +
// ingest), create (with art), delete. WRITES the real CardMocks.php and art folders for ONE test card whose id comes from `nextnumber`, and
// removes it through the tool's own `delete` in a finally — it never leaves residue, even when a check throws. Plan Task 7.
//   docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 php -d xdebug.mode=off SWUSim/DevTools/tests/mock_builder_endpoint_test.php
$ROOT = dirname(__DIR__, 3);
chdir($ROOT);
require_once './AppCore/SWU/MockCardMerge.php';
$URL = 'http://localhost/TCGEngine/zzPreviewTool.php';
$fails = 0;
$check = function ($ok, $msg) use (&$fails) { echo ($ok ? 'PASS' : 'FAIL') . ": $msg\n"; if (!$ok) $fails++; };

function BuilderPost(string $url, array $fields): ?array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $fields, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120]);
    $raw = curl_exec($ch);
    curl_close($ch);
    clearstatcache(true);   // the server changed files behind this process's back: a cached is_file() would lie about them
    $j = is_string($raw) ? json_decode($raw, true) : null;
    return is_array($j) ? $j : ['_raw' => is_string($raw) ? substr($raw, 0, 200) : ''];
}
$img = "$ROOT/AppCore/SWU/Images";

// a real PNG upload
$png = sys_get_temp_dir() . '/builder_up_' . getmypid() . '.png';
$im = new Imagick(); $im->newImage(300, 200, new ImagickPixel('rgb(180,40,40)'));
$d = new ImagickDraw(); $d->setFillColor(new ImagickPixel('rgb(40,160,40)')); $d->rectangle(150, 0, 299, 99); $im->drawImage($d);
$im->setImageFormat('png'); $im->writeImage($png);
$txt = sys_get_temp_dir() . '/builder_up_' . getmypid() . '.txt'; file_put_contents($txt, 'not an image');

$cardID = '';
try {
    // ── nextnumber ──────────────────────────────────────────────────────────────────────────────────
    $r = BuilderPost("$URL?rootName=SWUSim", ['rootName' => 'SWUSim', 'action' => 'nextnumber', 'set' => 'MOB1']);
    $check(!empty($r['ok']) && preg_match('/^MOB1_\d{3}$/', (string)($r['cardID'] ?? '')) === 1, 'nextnumber(MOB1) returns a MOB1_NNN id: ' . json_encode($r));
    $cardID = (string)($r['cardID'] ?? '');
    $r2 = BuilderPost($URL, ['rootName' => 'SWUSim', 'action' => 'nextnumber', 'set' => '../x']);
    $check(empty($r2['ok']), 'nextnumber refuses a malformed set');

    // ── upload ──────────────────────────────────────────────────────────────────────────────────────
    $up = BuilderPost($URL, ['rootName' => 'SWUSim', 'action' => 'upload', 'cardID' => $cardID, 'kind' => 'Unit', 'zoom' => '1.5', 'offsetX' => '10', 'offsetY' => '-5',
                             'front' => new CURLFile($png, 'image/png', 'front.png')]);
    $check(!empty($up['ok']), 'upload of a PNG succeeds: ' . json_encode($up));
    $webp = "$img/WebpImages/mock_$cardID.webp";
    $check(is_file($webp), 'mock_<id>.webp exists');
    if (is_file($webp)) { $i = new Imagick($webp); $check($i->getImageWidth() === 450 && $i->getImageHeight() === 628, 'the art is the 450x628 canvas'); }
    $check(is_file("$img/concat/mock_$cardID.webp") && is_file("$img/crops/mock_{$cardID}_cropped.png"), 'concat and crop images were derived');
    $check(count(glob("$img/MockUploads/$cardID.*")) === 1, 'the original is kept under MockUploads');

    $bad = BuilderPost($URL, ['rootName' => 'SWUSim', 'action' => 'upload', 'cardID' => $cardID, 'kind' => 'Unit', 'front' => new CURLFile($txt, 'image/png', 'evil.png')]);
    $check(empty($bad['ok']), 'a non-image upload is refused (even claiming image/png)');
    $bad = BuilderPost($URL, ['rootName' => 'SWUSim', 'action' => 'upload', 'cardID' => '../../x', 'kind' => 'Unit', 'front' => new CURLFile($png, 'image/png', 'a.png')]);
    $check(empty($bad['ok']), 'a path-shaped card id is refused');
    $bad = BuilderPost($URL, ['rootName' => 'SWUSim', 'action' => 'upload', 'cardID' => $cardID, 'kind' => 'Banana', 'front' => new CURLFile($png, 'image/png', 'a.png')]);
    $check(empty($bad['ok']), 'an unknown kind is refused');
    $bad = BuilderPost($URL, ['rootName' => 'SWUSim', 'action' => 'upload', 'cardID' => $cardID, 'kind' => 'Unit']);
    $check(empty($bad['ok']), 'an upload with no file is refused');

    // ── create ──────────────────────────────────────────────────────────────────────────────────────
    $mock = ['title' => 'Builder Test Card', 'type' => 'Unit', 'arena' => 'Ground', 'cost' => 2, 'power' => 2, 'hp' => 2, 'aspect' => ['Command'], 'trait' => ['Test'],
             'text' => '', 'unique' => false, 'rarity' => '', 'set' => 'MOB1', 'imageUrl' => '', 'imageSource' => 'upload',
             'frame' => ['zoom' => 1.5, 'offsetX' => 10, 'offsetY' => -5]];
    $cr = BuilderPost($URL, ['rootName' => 'SWUSim', 'action' => 'create', 'cardID' => $cardID, 'mock' => json_encode($mock)]);
    $check(!empty($cr['ok']), 'create succeeds: ' . json_encode($cr));
    $entries = SWULoadMockCards();
    $e = $entries[$cardID] ?? null;
    $check(is_array($e) && $e['title'] === 'Builder Test Card', 'the entry is in CardMocks.php');
    $check(is_array($e) && ($e['imageUrl'] ?? '') === '' && ($e['imageSource'] ?? '') === 'upload', 'an uploaded card has no imageUrl and imageSource upload');
    $check(is_array($e) && is_array($e['frame'] ?? null) && $e['frame']['zoom'] == 1.5, 'the framing parameters are kept (re-framing later)');
    $check(is_array($e) && ($e['rarity'] ?? '') === 'Special', 'a MOB1 card with no rarity is Special');
} finally {
    // ── delete (also the cleanup) ───────────────────────────────────────────────────────────────────
    if ($cardID !== '') {
        $del = BuilderPost($URL, ['rootName' => 'SWUSim', 'action' => 'delete', 'cardID' => $cardID]);
        // a card whose create failed has no entry; make sure the art is gone regardless
        foreach (["$img/WebpImages/mock_$cardID.webp", "$img/concat/mock_$cardID.webp", "$img/crops/mock_{$cardID}_cropped.png"] as $f) { if (is_file($f)) @unlink($f); }
        foreach ((array)glob("$img/MockUploads/$cardID.*") as $f) @unlink($f);
        $left = (SWULoadMockCards()[$cardID] ?? null) !== null;
        $check(!$left, 'cleanup: the entry is gone');
    }
    @unlink($png); @unlink($txt);
}
// the delete action itself removes ALL the art, originals included (checked after a fresh upload+create above has been cleaned: re-run a mini cycle)
$c2 = BuilderPost($URL, ['rootName' => 'SWUSim', 'action' => 'nextnumber', 'set' => 'MOB1'])['cardID'] ?? '';
if ($c2 !== '') {
    $png2 = sys_get_temp_dir() . '/builder_up2_' . getmypid() . '.png';
    $im2 = new Imagick(); $im2->newImage(120, 160, new ImagickPixel('blue')); $im2->setImageFormat('png'); $im2->writeImage($png2);
    BuilderPost($URL, ['rootName' => 'SWUSim', 'action' => 'upload', 'cardID' => $c2, 'kind' => 'Unit', 'front' => new CURLFile($png2, 'image/png', 'a.png')]);
    BuilderPost($URL, ['rootName' => 'SWUSim', 'action' => 'create', 'cardID' => $c2, 'mock' => json_encode(['title' => 'T2', 'type' => 'Unit', 'set' => 'MOB1', 'imageSource' => 'upload'])]);
    BuilderPost($URL, ['rootName' => 'SWUSim', 'action' => 'delete', 'cardID' => $c2]);
    $gone = !is_file("$img/WebpImages/mock_$c2.webp") && !is_file("$img/concat/mock_$c2.webp") && !is_file("$img/crops/mock_{$c2}_cropped.png") && count(glob("$img/MockUploads/$c2.*")) === 0;
    $check($gone, 'delete removes the art AND the kept original');
    foreach (["$img/WebpImages/mock_$c2.webp", "$img/concat/mock_$c2.webp", "$img/crops/mock_{$c2}_cropped.png"] as $f) if (is_file($f)) @unlink($f);
    foreach ((array)glob("$img/MockUploads/$c2.*") as $f) @unlink($f);
    @unlink($png2);
}
// An upload that was never SAVED (no mock entry) leaves art and an original: the tool's delete must remove those too (and say ok), or abandoned
// uploads become orphans nobody can remove from the page.
$c3 = BuilderPost($URL, ['rootName' => 'SWUSim', 'action' => 'nextnumber', 'set' => 'MOB1'])['cardID'] ?? '';
if ($c3 !== '') {
    $png3 = sys_get_temp_dir() . '/builder_up3_' . getmypid() . '.png';
    $im3 = new Imagick(); $im3->newImage(80, 120, new ImagickPixel('green')); $im3->setImageFormat('png'); $im3->writeImage($png3);
    BuilderPost($URL, ['rootName' => 'SWUSim', 'action' => 'upload', 'cardID' => $c3, 'kind' => 'Unit', 'front' => new CURLFile($png3, 'image/png', 'a.png')]);
    $had = is_file("$img/WebpImages/mock_$c3.webp") && count(glob("$img/MockUploads/$c3.*")) === 1;
    $del3 = BuilderPost($URL, ['rootName' => 'SWUSim', 'action' => 'delete', 'cardID' => $c3]);
    $check($had, 'setup: an unsaved upload left art and an original');
    $check(!empty($del3['ok']), 'delete of an unsaved upload says ok: ' . json_encode($del3));
    $check(!is_file("$img/WebpImages/mock_$c3.webp") && !is_file("$img/concat/mock_$c3.webp") && !is_file("$img/crops/mock_{$c3}_cropped.png") && count(glob("$img/MockUploads/$c3.*")) === 0, 'delete of an unsaved upload removes its art and original');
    $evil = BuilderPost($URL, ['rootName' => 'SWUSim', 'action' => 'delete', 'cardID' => '../../AppCore/x']);
    $check(empty($evil['ok']), 'delete refuses a path-shaped card id');
    foreach (["$img/WebpImages/mock_$c3.webp", "$img/concat/mock_$c3.webp", "$img/crops/mock_{$c3}_cropped.png"] as $f) if (is_file($f)) @unlink($f);
    foreach ((array)glob("$img/MockUploads/$c3.*") as $f) @unlink($f);
    @unlink($png3);
}
echo $fails === 0 ? "\nALL PASS\n" : "\n$fails FAILED\n";
exit($fails === 0 ? 0 : 1);
