<?php
/** Stores one boat photo sent by js/admin-photos.js and answers with its path as JSON. */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../includes/boat-photos.php';

header('Content-Type: application/json');
$reply = function (int $code, array $data): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
};

if (!admin_logged_in()) {
    $reply(401, ['error' => 'You have been signed out. Log in again in another tab, then retry.']);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check()) {
    $reply(400, ['error' => 'This page is out of date. Save your text elsewhere and reload it.']);
}
try {
    $reply(200, ['path' => store_boat_photo($_FILES['photo'] ?? [])]);
} catch (RuntimeException $e) {
    $reply(422, ['error' => $e->getMessage()]);
}
