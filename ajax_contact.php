<?php
/**
 * Public Contact Form AJAX Endpoint
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

if (!verify_csrf()) {
    json_response(['ok' => false, 'error' => 'Security validation failed. Please reload the page.'], 403);
}

// Honeypot check to silently deflect automated bots
if (!empty($_POST['website_hp'])) {
    json_response(['ok' => true, 'message' => 'Thank you! Your message has been sent.']);
}

$name = trim((string)($_POST['sender_name'] ?? ''));
$email = trim((string)($_POST['sender_email'] ?? ''));
$subject = trim((string)($_POST['subject'] ?? ''));
$message = trim((string)($_POST['message'] ?? ''));

if ($name === '' || $email === '' || $message === '') {
    json_response(['ok' => false, 'error' => 'Please fill in your name, email, and message.'], 422);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    json_response(['ok' => false, 'error' => 'Please enter a valid email address.'], 422);
}

$pdo = getDB();
ensure_multiuser_schema($pdo);

if (!check_rate_limit($pdo, 'contact_submit', 15, 600, true)) {
    json_response(['ok' => false, 'error' => 'Too many messages sent recently. Please wait a few minutes.'], 429);
}

$targetUserId = (int)($_POST['portfolio_user_id'] ?? 0);
if ($targetUserId > 0) {
    $stUser = $pdo->prepare('SELECT id FROM admins WHERE id = ? LIMIT 1');
    $stUser->execute([$targetUserId]);
    if (!$stUser->fetchColumn()) {
        json_response(['ok' => false, 'error' => 'Recipient portfolio not found.'], 404);
    }
} else {
    $targetUserId = resolve_public_portfolio_owner($pdo)['id'];
}
$stmt = $pdo->prepare(
    'INSERT INTO contact_messages (user_id, sender_name, sender_email, subject, message) VALUES (?, ?, ?, ?, ?)'
);
$stmt->execute([
    $targetUserId,
    mb_substr($name, 0, 120),
    mb_substr($email, 0, 150),
    mb_substr($subject, 0, 180),
    mb_substr($message, 0, 3000),
]);

json_response(['ok' => true, 'message' => 'Thank you! Your message has been sent.']);
