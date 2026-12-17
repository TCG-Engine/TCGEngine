<?php
// Mock-card ART: framing an uploaded render onto the official canvas, ingesting it through the existing art pipeline, and numbering
// MOB1 cards. Spec: docs/superpowers/specs/2026-12-17-swusim-mock-builder-image-reader-design.md (Positioning the image / Ingest).
//
// ⚠ Pure PHP + Imagick. NO include of the card dictionary or DeckImport (see the 2026-12-16 blank-board incident). WebP via Imagick only.
// ⚠ The art pipeline (zzImageConverter.php CheckImage) gates HTTP requests on a logged-in moderator and uses cwd-relative includes, so the
// INGEST runs it through a CLI runner (SWUSim/DevTools/mock-art-ingest.php), exactly as the preview tool already shells out for regeneration.
require_once __DIR__ . '/MockCardMerge.php';   // SWULoadMockCards / SWUIsMockCardID (pure data)

const SWU_MOCK_ZOOM_MIN = 0.25;
const SWU_MOCK_ZOOM_MAX = 4.0;
const SWU_MOCK_MAX_UPLOAD_BYTES = 40 * 1024 * 1024;

// The OFFICIAL canvas for a card kind: leader fronts and bases are landscape, everything else portrait (zzImageConverter.php _cardCanvas).
function SWUMockCanvas(string $kind): array {
    static $canvases = [
        'Leader' => [628, 450], 'Base' => [628, 450],
        'Unit' => [450, 628], 'PilotUnit' => [450, 628], 'Event' => [450, 628], 'Upgrade' => [450, 628], 'Token' => [450, 628], 'LeaderBack' => [450, 628],
    ];
    if (!isset($canvases[$kind])) throw new InvalidArgumentException("Unknown card kind '$kind'.");
    return $canvases[$kind];
}

// The type string CheckImage() wants for the derived concat/crop images, per kind.
function _SWUMockConcatType(string $kind): string {
    static $map = ['Leader' => 'Leader', 'LeaderBack' => 'LeaderUnit', 'Base' => 'Base', 'Unit' => 'Unit', 'PilotUnit' => 'Unit',
                   'Event' => 'Event', 'Upgrade' => 'Upgrade', 'Token' => 'Token Unit'];
    return $map[$kind];
}

// Place the upload on the canvas. ONE rule, shared with the browser preview: scale = zoom × cover-scale (zoom 1 = the image just covers the
// canvas), the image is centred then shifted by (offsetX, offsetY) canvas pixels, and any uncovered area is opaque black. The visible part is
// cut from the ORIGINAL and resampled once (Lanczos), so the saved art is never derived from a preview.
function SWUMockFrame(string $srcPath, string $kind, float $zoom, float $offsetX, float $offsetY): Imagick {
    [$cw, $ch] = SWUMockCanvas($kind);
    $zoom = max(SWU_MOCK_ZOOM_MIN, min(SWU_MOCK_ZOOM_MAX, $zoom));
    $canvas = new Imagick();
    $canvas->newImage($cw, $ch, new ImagickPixel('black'));
    $canvas->setImageFormat('png');

    $src = new Imagick($srcPath . '[0]');   // first frame only
    $iw = $src->getImageWidth(); $ih = $src->getImageHeight();
    if ($iw < 1 || $ih < 1) return $canvas;
    $scale = $zoom * max($cw / $iw, $ch / $ih);
    $dw = $iw * $scale; $dh = $ih * $scale;
    $x = ($cw - $dw) / 2 + $offsetX; $y = ($ch - $dh) / 2 + $offsetY;

    // The part of the scaled image that lies on the canvas, in canvas pixels...
    $dx0 = max(0, (int)floor($x)); $dy0 = max(0, (int)floor($y));
    $dx1 = min($cw, (int)ceil($x + $dw)); $dy1 = min($ch, (int)ceil($y + $dh));
    if ($dx1 <= $dx0 || $dy1 <= $dy0) return $canvas;   // dragged entirely off the canvas: all black
    // ...and the matching rectangle of the original.
    $sx0 = max(0, (int)floor(($dx0 - $x) / $scale)); $sy0 = max(0, (int)floor(($dy0 - $y) / $scale));
    $sx1 = min($iw, (int)ceil(($dx1 - $x) / $scale)); $sy1 = min($ih, (int)ceil(($dy1 - $y) / $scale));
    $src->cropImage(max(1, $sx1 - $sx0), max(1, $sy1 - $sy0), $sx0, $sy0);
    $src->setImagePage(0, 0, 0, 0);
    $src->resizeImage($dx1 - $dx0, $dy1 - $dy0, Imagick::FILTER_LANCZOS, 1, false);
    $canvas->compositeImage($src, Imagick::COMPOSITE_OVER, $dx0, $dy0);   // OVER black: transparency flattens to black
    $canvas->setImageFormat('png');
    return $canvas;
}

// The next free 3-digit number for $set: one more than the highest number seen in the mock entries AND in mock_<set>_NNN*.webp art files
// (an art file with no entry still reserves its number). '001' for an unused set.
function SWUMockNextNumber(string $set, string $mocksPath = '', string $artDir = ''): string {
    $max = 0;
    $set = strtoupper($set);
    foreach (array_keys(SWULoadMockCards($mocksPath)) as $id) {
        if (preg_match('/^' . preg_quote($set, '/') . '_(\d{3})$/', (string)$id, $m)) $max = max($max, intval($m[1]));
    }
    if ($artDir === '') $artDir = __DIR__ . '/Images/WebpImages';
    foreach ((array)glob(rtrim($artDir, '/') . '/mock_' . $set . '_*.webp') as $f) {
        if (preg_match('/mock_' . preg_quote($set, '/') . '_(\d{3})/', basename($f), $m)) $max = max($max, intval($m[1]));
    }
    return str_pad((string)($max + 1), 3, '0', STR_PAD_LEFT);
}

function _SWUMockPhpCli(): string {
    if (PHP_BINARY !== '' && is_executable(PHP_BINARY) && php_sapi_name() === 'cli') return PHP_BINARY;   // PHP_BINARY is empty under apache2handler
    $out = []; $code = 0;
    exec('command -v php 2>/dev/null', $out, $code);
    if ($code === 0 && !empty($out[0]) && is_executable(trim($out[0]))) return trim($out[0]);
    foreach (['/usr/local/bin/php', '/usr/bin/php'] as $c) if (is_executable($c)) return $c;
    return '';
}

// Ingest one face: validate, keep the original (untracked, MockUploads/), frame it, and run the framed canvas through CheckImage() so it
// becomes mock_<id>[_back].webp + concat/ + crops/ exactly like downloaded art. $frame = ['zoom'=>float,'offsetX'=>float,'offsetY'=>float].
// Returns ['ok'=>bool, 'error'=>string, 'files'=>string[]].
function SWUMockIngestUpload(string $cardID, string $kind, string $srcPath, array $frame, bool $isBack, string $rootPath = ''): array {
    $fail = fn(string $e) => ['ok' => false, 'error' => $e, 'files' => []];
    if (!SWUIsMockCardID($cardID)) return $fail("'$cardID' is not a valid SET_NNN card id.");
    try { SWUMockCanvas($kind); } catch (InvalidArgumentException $e) { return $fail($e->getMessage()); }
    if (!is_file($srcPath)) return $fail('The uploaded file is missing.');
    if (filesize($srcPath) > SWU_MOCK_MAX_UPLOAD_BYTES) return $fail('The image is larger than 40 MB.');
    $info = @getimagesize($srcPath);   // sniffs the CONTENT, never the file name
    $extByType = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'];
    if (!$info || !isset($extByType[$info[2]])) return $fail('That file is not a PNG, JPEG, WebP or GIF image.');
    $ext = $extByType[$info[2]];

    if ($rootPath === '') $rootPath = __DIR__ . '/Images';
    $rootPath = rtrim($rootPath, '/');
    foreach (['MockUploads', 'TempImages', 'WebpImages', 'concat', 'crops'] as $d) {
        if (!is_dir("$rootPath/$d") && !@mkdir("$rootPath/$d", 0775, true)) return $fail("Cannot create $rootPath/$d.");
    }
    $name = $cardID . ($isBack ? '_back' : '');
    foreach ((array)glob("$rootPath/MockUploads/$name.*") as $old) @unlink($old);   // one original per face
    if (!@copy($srcPath, "$rootPath/MockUploads/$name.$ext")) return $fail('Could not keep the original upload.');

    try {
        $framed = SWUMockFrame($srcPath, $kind, floatval($frame['zoom'] ?? 1.0), floatval($frame['offsetX'] ?? 0), floatval($frame['offsetY'] ?? 0));
        $framedPath = "$rootPath/TempImages/$name.framed.png";
        $framed->writeImage($framedPath);
    } catch (Throwable $e) {
        return $fail('Framing failed: ' . $e->getMessage());
    }

    $php = _SWUMockPhpCli();
    if ($php === '') return $fail('No PHP CLI binary found to run the art pipeline.');
    $cmd = escapeshellarg($php) . ' ' . escapeshellarg(__DIR__ . '/../../SWUSim/DevTools/mock-art-ingest.php')
         . ' --root=' . escapeshellarg($rootPath) . ' --id=' . escapeshellarg('mock_' . $name)
         . ' --file=' . escapeshellarg($framedPath) . ' --type=' . escapeshellarg(_SWUMockConcatType($kind)) . ' 2>&1';
    $out = []; $code = 0;
    exec($cmd, $out, $code);
    @unlink($framedPath);
    $webp = "$rootPath/WebpImages/mock_$name.webp";
    if ($code !== 0 || !is_file($webp)) return $fail('The art pipeline failed: ' . substr(implode(' ', $out), 0, 300));
    return ['ok' => true, 'error' => '', 'files' => array_values(array_filter([$webp, "$rootPath/concat/mock_$name.webp", "$rootPath/crops/mock_{$name}_cropped.png"], 'is_file'))];
}
