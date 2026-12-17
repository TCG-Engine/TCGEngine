<?php
// Mock-card art INGEST (AppCore/SWU/MockArt.php): an upload is framed, kept (untracked), and run through the existing CheckImage() so it
// gets the same canvas normalisation, mock_<id>.webp, concat/ and crops/ as downloaded art. Plus MOB1 numbering. Plan Task 2.
//   docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 php -d xdebug.mode=off SWUSim/DevTools/tests/mock_art_ingest_test.php
$ROOT = dirname(__DIR__, 3);
chdir($ROOT);
require_once './AppCore/SWU/MockArt.php';
$fails = 0;
$check = function ($ok, $msg) use (&$fails) { echo ($ok ? 'PASS' : 'FAIL') . ": $msg\n"; if (!$ok) $fails++; };

$root = sys_get_temp_dir() . '/mockingest_' . getmypid();
foreach (['WebpImages', 'concat', 'crops', 'TempImages', 'MockUploads'] as $d) mkdir("$root/$d", 0777, true);
$src = "$root/in.png";
$im = new Imagick(); $im->newImage(300, 200, new ImagickPixel('rgb(200,40,40)'));   // not uniform: a re-framing must change the bytes
foreach ([[150, 0, 'rgb(40,200,40)'], [0, 100, 'rgb(40,40,200)'], [150, 100, 'rgb(220,220,40)']] as [$qx, $qy, $qc]) {
    $d = new ImagickDraw(); $d->setFillColor(new ImagickPixel($qc)); $d->rectangle($qx, $qy, $qx + 149, $qy + 99); $im->drawImage($d);
}
$im->setImageFormat('png'); $im->writeImage($src);
$frame = ['zoom' => 1.0, 'offsetX' => 0, 'offsetY' => 0];

// ── a unit (portrait) ───────────────────────────────────────────────────────────────────────────────
$r = SWUMockIngestUpload('MOB1_001', 'Unit', $src, $frame, false, $root);
$check(!empty($r['ok']), 'ingest of a unit succeeds: ' . json_encode($r['error'] ?? ''));
$w = "$root/WebpImages/mock_MOB1_001.webp";
$check(is_file($w), 'mock_MOB1_001.webp is written');
if (is_file($w)) { $i = new Imagick($w); $check($i->getImageWidth() === 450 && $i->getImageHeight() === 628, 'the art is exactly the 450x628 canvas'); }
$check(is_file("$root/concat/mock_MOB1_001.webp"), 'the concat image is derived');
$check(is_file("$root/crops/mock_MOB1_001_cropped.png"), 'the crop image is derived');
$kept = glob("$root/MockUploads/MOB1_001.*");
$check(count($kept) === 1 && preg_match('/\.png$/', $kept[0]), 'the ORIGINAL is kept under MockUploads with its detected extension');

// ── a leader front is landscape; its back is portrait ───────────────────────────────────────────────
$r = SWUMockIngestUpload('MOB1_002', 'Leader', $src, $frame, false, $root);
$i = is_file("$root/WebpImages/mock_MOB1_002.webp") ? new Imagick("$root/WebpImages/mock_MOB1_002.webp") : null;
$check(!empty($r['ok']) && $i && $i->getImageWidth() === 628 && $i->getImageHeight() === 450, 'a leader front is 628x450');
$r = SWUMockIngestUpload('MOB1_002', 'LeaderBack', $src, $frame, true, $root);
$i = is_file("$root/WebpImages/mock_MOB1_002_back.webp") ? new Imagick("$root/WebpImages/mock_MOB1_002_back.webp") : null;
$check(!empty($r['ok']) && $i && $i->getImageWidth() === 450 && $i->getImageHeight() === 628, 'its back (_back) is 450x628');

// ── re-framing replaces the art (overwrite) ─────────────────────────────────────────────────────────
$before = md5_file($w);
SWUMockIngestUpload('MOB1_001', 'Unit', $src, ['zoom' => 2.0, 'offsetX' => 40, 'offsetY' => 0], false, $root);
$check(md5_file($w) !== $before, 're-ingesting with a different framing overwrites the art');

// ── refusals ────────────────────────────────────────────────────────────────────────────────────────
$evil = "$root/evil.png.php"; file_put_contents($evil, '<?php echo "x";');
$n0 = count(glob("$root/*/*"));
$r = SWUMockIngestUpload('MOB1_003', 'Unit', $evil, $frame, false, $root);
$check(empty($r['ok']) && count(glob("$root/*/*")) === $n0, 'a non-image is refused and writes nothing');
$r = SWUMockIngestUpload('MOB1_004', 'Unit', "$root/missing.png", $frame, false, $root);
$check(empty($r['ok']), 'a missing file is refused');
$r = SWUMockIngestUpload('../../etc/passwd', 'Unit', $src, $frame, false, $root);
$check(empty($r['ok']) && !is_file("$root/../../etc/mock_passwd.webp"), 'a path-shaped card id is refused');
$r = SWUMockIngestUpload('MOB1_005', 'Banana', $src, $frame, false, $root);
$check(empty($r['ok']), 'an unknown kind is refused');

// ── numbering ──────────────────────────────────────────────────────────────────────────────────────
$mocks = "$root/CardMocks.php";
file_put_contents($mocks, "<?php return array('MOB1_007' => array('title' => 'x'), 'SKY_010' => array('title' => 'y'));");
$check(SWUMockNextNumber('MOB1', $mocks, "$root/WebpImages") === '008', 'next MOB1 number = highest existing + 1 (entries AND art files; 007 vs art 002 → 008)');
$check(SWUMockNextNumber('SKY', $mocks, "$root/WebpImages") === '011', 'numbering is per set');
$check(SWUMockNextNumber('MOB9', $mocks, "$root/WebpImages") === '001', 'an unused set starts at 001');
touch("$root/WebpImages/mock_MOB1_012.webp");
$check(SWUMockNextNumber('MOB1', $mocks, "$root/WebpImages") === '013', 'an art file with no entry still counts (no reuse of a number)');

// cleanup (everything under our own temp root)
$rm = function ($d) use (&$rm) { foreach (glob($d . '/*') ?: [] as $f) { is_dir($f) ? $rm($f) : @unlink($f); } @rmdir($d); };
$rm($root);
echo $fails === 0 ? "\nALL PASS\n" : "\n$fails FAILED\n";
exit($fails === 0 ? 0 : 1);
