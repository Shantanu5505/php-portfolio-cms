<?php
/**
 * AJAX Endpoint: Instant Auto Background Removal & Signature Computerization Preview
 */

declare(strict_types=1);
@set_time_limit(90);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__, 2) . '/includes/media_processor.php';

$admin = require_admin_auth(true);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

if (!verify_csrf()) {
    json_response(['ok' => false, 'error' => 'Invalid CSRF token.'], 403);
}

$mode = (string)($_POST['mode'] ?? 'remove_bg');
$subdir = preg_replace('/[^a-z0-9_-]/i', '', (string)($_POST['subdir'] ?? 'branding')) ?: 'branding';
$inkColor = (string)($_POST['ink_color'] ?? '#FFFFFF');
$tolerance = (float)($_POST['tolerance'] ?? 40.0);

// Support base64 PNG from interactive signature pad
if ($mode === 'signature_pad' && !empty($_POST['image_data'])) {
    $dataUri = (string)$_POST['image_data'];
    if (!preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $dataUri, $m)) {
        json_response(['ok' => false, 'error' => 'Invalid signature canvas data.'], 422);
    }
    $bytes = base64_decode($m[1], true);
    if ($bytes === false || strlen($bytes) < 50) {
        json_response(['ok' => false, 'error' => 'Empty signature canvas.'], 422);
    }
    $tmp = tempnam(sys_get_temp_dir(), 'sigpad_') . '.png';
    file_put_contents($tmp, $bytes);
    $res = process_computerize_signature($tmp, $subdir, $inkColor);
    @unlink($tmp);
    if (!$res['ok']) {
        json_response(['ok' => false, 'error' => $res['error'] ?? 'Conversion failed.'], 422);
    }
    json_response([
        'ok'   => true,
        'path' => $res['path'],
        'url'  => asset_url($res['path']),
    ]);
}

if (empty($_FILES['image']['name'])) {
    json_response(['ok' => false, 'error' => 'Please upload an image file.'], 422);
}

$up = handle_file_upload($_FILES['image'], $subdir, 'image', 8388608);
if (!$up['ok']) {
    json_response(['ok' => false, 'error' => $up['error'] ?? 'Upload failed.'], 422);
}

// Allow pre-segmented client-side neural PNG cutouts to save directly without re-running flood-fill
if ($mode === 'save_cutout') {
    json_response([
        'ok'   => true,
        'path' => $up['path'],
        'url'  => asset_url($up['path']),
    ]);
}

$srcFull = ROOT_PATH . '/' . $up['path'];

if ($mode === 'signature') {
    $res = process_computerize_signature($srcFull, $subdir, $inkColor);
    // Clean up raw photo after creating computerized SVG
    delete_uploaded_file($up['path']);
    if (!$res['ok']) {
        json_response(['ok' => false, 'error' => $res['error'] ?? 'Signature conversion failed.'], 422);
    }
    json_response([
        'ok'   => true,
        'path' => $res['path'],
        'url'  => asset_url($res['path']),
    ]);
}

$res = process_remove_background($srcFull, $subdir, $tolerance);
if (!$res['ok']) {
    json_response(['ok' => false, 'error' => $res['error'] ?? 'Background removal failed.'], 422);
}
// Clean up intermediate un-cut file
delete_uploaded_file($up['path']);

json_response([
    'ok'   => true,
    'path' => $res['path'],
    'url'  => asset_url($res['path']),
]);
