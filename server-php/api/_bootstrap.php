<?php
// Included by every api/*.php endpoint: CORS, error visibility, and the
// shared helpers (db.php, Game, Questions).

error_reporting(E_ALL);
ini_set('display_errors', '0'); // never leak PHP errors into JSON responses
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../lib/Game.php';
require_once __DIR__ . '/../lib/Questions.php';

function quiz_sanitize_name($name) {
    if (!is_string($name)) return '';
    return mb_substr(trim($name), 0, 20);
}

// Occasionally sweeps rooms nobody has touched in 3+ hours, standing in for
// the Node server's setInterval cleanup (PHP has no background timer here).
function quiz_maybe_cleanup_old_rooms() {
    if (random_int(1, 20) !== 1) return;
    $threshold = quiz_now_ms() - (3 * 60 * 60 * 1000);
    $pdo = quiz_db();
    $stmt = $pdo->prepare('DELETE FROM rooms WHERE updated_at < ?');
    $stmt->execute([$threshold]);
}
