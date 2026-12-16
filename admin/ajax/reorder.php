<?php
/**
 * AJAX Drag-and-Drop Reorder Endpoint
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

$admin = require_admin_auth(true);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

$raw = file_get_contents('php://input');
$payload = json_decode($raw ?: '', true);
if (!is_array($payload)) {
    json_response(['ok' => false, 'error' => 'Invalid JSON payload.'], 400);
}

if (!verify_csrf($payload['csrf_token'] ?? null)) {
    json_response(['ok' => false, 'error' => 'Invalid CSRF token.'], 403);
}

$allowedTables = [
    'skills',
    'projects',
    'project_images',
    'experience',
    'education',
    'certifications',
    'social_links',
];

$table = (string)($payload['table'] ?? '');
$order = $payload['order'] ?? [];

if (!in_array($table, $allowedTables, true) || !is_array($order) || empty($order)) {
    json_response(['ok' => false, 'error' => 'Invalid table or order payload.'], 400);
}

$pdo = getDB();
ensure_multiuser_schema($pdo);
$uid = (int)$admin['id'];
try {
    $pdo->beginTransaction();
    if ($table === 'project_images') {
        $stmt = $pdo->prepare(
            'UPDATE project_images SET sort_order = ? WHERE id = ? AND project_id IN (SELECT id FROM projects WHERE user_id = ?)'
        );
        $position = 1;
        foreach ($order as $id) {
            $intId = (int)$id;
            if ($intId > 0) {
                $stmt->execute([$position, $intId, $uid]);
                $position++;
            }
        }
    } else {
        $stmt = $pdo->prepare("UPDATE `{$table}` SET sort_order = ? WHERE id = ? AND user_id = ?");
        $position = 1;
        foreach ($order as $id) {
            $intId = (int)$id;
            if ($intId > 0) {
                $stmt->execute([$position, $intId, $uid]);
                $position++;
            }
        }
    }
    log_activity($pdo, $admin['id'], 'Reorder', ucfirst($table), "Reordered " . count($order) . " {$table} items via drag-and-drop");
    $pdo->commit();
    json_response(['ok' => true]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    json_response(['ok' => false, 'error' => 'Database error while reordering.'], 500);
}
