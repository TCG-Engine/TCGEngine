<?php
// CLI runner for AppCore/SWU/MockArt.php: runs ONE already-framed canvas through CheckImage() (WebpImages/ + concat/ + crops/).
// Separate from the web request because zzImageConverter.php gates HTTP on a logged-in moderator and includes by cwd-relative path.
//   php SWUSim/DevTools/mock-art-ingest.php --root=<abs images root> --id=mock_MOB1_001 --file=<abs framed png> --type=Unit
if (php_sapi_name() !== 'cli') { http_response_code(404); exit; }
error_reporting(E_ALL & ~E_DEPRECATED);
$o = getopt('', ['root:', 'id:', 'file:', 'type:']);
foreach (['root', 'id', 'file', 'type'] as $k) { if (empty($o[$k])) { fwrite(STDERR, "missing --$k\n"); exit(2); } }
if (!preg_match('/^mock_[A-Z0-9]{2,5}_[A-Za-z0-9]{2,4}(_back)?$/', $o['id']) || !is_file($o['file'])) { fwrite(STDERR, "bad --id or --file\n"); exit(2); }
chdir(dirname(__DIR__, 2));   // zzImageConverter.php includes './AccountFiles/...'
ob_start();                   // CheckImage echoes progress HTML
try {
    require_once './zzImageConverter.php';
    CheckImage($o['id'], 'file://' . $o['file'], $o['type'], false, 'SOR', $o['root'], false, true);
} catch (Throwable $e) {
    ob_end_clean();
    fwrite(STDERR, 'ingest failed: ' . $e->getMessage() . "\n");
    exit(1);
}
ob_end_clean();
echo json_encode(['ok' => true, 'id' => $o['id']]) . "\n";
