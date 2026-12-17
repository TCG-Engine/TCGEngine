<?php
// Mock-card art framing (AppCore/SWU/MockArt.php): an uploaded image is placed on the OFFICIAL canvas by {zoom, offsetX, offsetY}.
// zoom 1.0 = "fills the canvas" (cover, centred); offsets are canvas pixels; black where the image does not cover. Plan Task 2.
//   docker exec -w /var/www/html/TCGEngine otmtcge-swusim-web-server-1 php -d xdebug.mode=off SWUSim/DevTools/tests/mock_art_framing_test.php
chdir(dirname(__DIR__, 3));
require_once './AppCore/SWU/MockArt.php';
$fails = 0;
$check = function ($ok, $msg) use (&$fails) { echo ($ok ? 'PASS' : 'FAIL') . ": $msg\n"; if (!$ok) $fails++; };

// A 100x100 source, one colour per quadrant: TL red, TR green, BL blue, BR yellow.
$src = sys_get_temp_dir() . '/mockframe_src_' . getmypid() . '.png';
$im = new Imagick(); $im->newImage(100, 100, new ImagickPixel('black'));
foreach ([[0, 0, 'rgb(255,0,0)'], [50, 0, 'rgb(0,255,0)'], [0, 50, 'rgb(0,0,255)'], [50, 50, 'rgb(255,255,0)']] as [$x, $y, $c]) {
    $d = new ImagickDraw(); $d->setFillColor(new ImagickPixel($c)); $d->rectangle($x, $y, $x + 49, $y + 49); $im->drawImage($d);
}
$im->setImageFormat('png'); $im->writeImage($src);

$px = function (Imagick $f, int $x, int $y): string { $c = $f->getImagePixelColor($x, $y)->getColor(); return $c['r'] . ',' . $c['g'] . ',' . $c['b']; };
$near = function (string $got, array $want) { [$r, $g, $b] = array_map('intval', explode(',', $got)); return abs($r - $want[0]) < 40 && abs($g - $want[1]) < 40 && abs($b - $want[2]) < 40; };
$RED = [255, 0, 0]; $GREEN = [0, 255, 0]; $BLUE = [0, 0, 255]; $YEL = [255, 255, 0]; $BLACK = [0, 0, 0];

// ── canvases ────────────────────────────────────────────────────────────────────────────────────────
foreach (['Leader' => [628, 450], 'Base' => [628, 450], 'Unit' => [450, 628], 'PilotUnit' => [450, 628], 'Event' => [450, 628], 'Upgrade' => [450, 628], 'Token' => [450, 628], 'LeaderBack' => [450, 628]] as $k => $wh) {
    $check(SWUMockCanvas($k) === $wh, "canvas for $k is {$wh[0]}x{$wh[1]}");
}
try { SWUMockCanvas('Banana'); $check(false, 'an unknown kind throws'); } catch (InvalidArgumentException $e) { $check(true, 'an unknown kind throws'); }

// ── fill (zoom 1) on a PORTRAIT canvas: the 100px image covers 450x628 at scale 6.28 → 628x628, centred ──────────────────────────
$f = SWUMockFrame($src, 'Unit', 1.0, 0, 0);
$check($f->getImageWidth() === 450 && $f->getImageHeight() === 628, 'fill: the frame is exactly the canvas size');
$check($near($px($f, 100, 100), $RED) && $near($px($f, 350, 100), $GREEN) && $near($px($f, 100, 520), $BLUE) && $near($px($f, 350, 520), $YEL), 'fill (portrait): the four quadrants land where expected');
// ── fill on a LANDSCAPE canvas ──────────────────────────────────────────────────────────────────────────
$f = SWUMockFrame($src, 'Leader', 1.0, 0, 0);
$check($f->getImageWidth() === 628 && $f->getImageHeight() === 450, 'fill (landscape): 628x450');
$check($near($px($f, 100, 100), $RED) && $near($px($f, 500, 100), $GREEN) && $near($px($f, 100, 350), $BLUE) && $near($px($f, 500, 350), $YEL), 'fill (landscape): the four quadrants land where expected');

// ── zoomed OUT: the image shrinks, the uncovered border is black ────────────────────────────────────────────
$f = SWUMockFrame($src, 'Unit', 0.5, 0, 0);
$check($near($px($f, 10, 10), $BLACK) && $near($px($f, 440, 620), $BLACK), 'zoom 0.5: the corners are black');
$check($near($px($f, 100, 200), $RED), 'zoom 0.5: the shrunken image is centred (its top-left quadrant at 100,200)');
// ── zoomed IN: only the middle of the image is visible ─────────────────────────────────────────────────────
$f = SWUMockFrame($src, 'Unit', 4.0, 0, 0);
$check($near($px($f, 5, 5), $RED) && $near($px($f, 445, 5), $GREEN) && $near($px($f, 5, 620), $BLUE) && $near($px($f, 445, 620), $YEL), 'zoom 4: the canvas corners show the four quadrants nearest the image centre');

// ── dragged: +100 px right leaves a black strip on the left ────────────────────────────────────────────────
$f = SWUMockFrame($src, 'Unit', 1.0, 100, 0);
$check($near($px($f, 5, 300), $BLACK) && $near($px($f, 40, 100), $RED), 'offsetX +100: a black strip on the left, the image beyond it');
$f = SWUMockFrame($src, 'Unit', 1.0, 0, -100);
$check($near($px($f, 100, 620), $BLACK), 'offsetY -100: a black strip at the bottom');

// ── far off the canvas / clamping ──────────────────────────────────────────────────────────────────────────
$f = SWUMockFrame($src, 'Unit', 1.0, 5000, 5000);
$check($f->getImageWidth() === 450 && $f->getImageHeight() === 628 && $near($px($f, 225, 314), $BLACK) && $near($px($f, 10, 10), $BLACK), 'dragged fully off the canvas: still a valid all-black canvas');
$a = SWUMockFrame($src, 'Unit', 9.0, 0, 0); $b = SWUMockFrame($src, 'Unit', 4.0, 0, 0);
$check($px($a, 5, 5) === $px($b, 5, 5) && $px($a, 445, 620) === $px($b, 445, 620), 'zoom above 4 is clamped to 4');
$a = SWUMockFrame($src, 'Unit', 0.01, 0, 0); $b = SWUMockFrame($src, 'Unit', 0.25, 0, 0);
$check($px($a, 225, 314) === $px($b, 225, 314), 'zoom below 0.25 is clamped to 0.25');

// ── transparency is flattened onto black ───────────────────────────────────────────────────────────────
$t = sys_get_temp_dir() . '/mockframe_alpha_' . getmypid() . '.png';
$ti = new Imagick(); $ti->newImage(100, 100, new ImagickPixel('transparent')); $ti->setImageFormat('png'); $ti->writeImage($t);
$f = SWUMockFrame($t, 'Unit', 1.0, 0, 0);
$check($near($px($f, 225, 314), $BLACK) && $f->getImagePixelColor(225, 314)->getColorValue(Imagick::COLOR_ALPHA) > 0.99, 'a transparent upload becomes opaque black');
@unlink($src); @unlink($t);

echo $fails === 0 ? "\nALL PASS\n" : "\n$fails FAILED\n";
exit($fails === 0 ? 0 : 1);
