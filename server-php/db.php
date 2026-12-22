<?php
// Shared PDO connection, built from config.php (see config.example.php).

// Thrown from inside quiz_with_room_lock() to abort the transaction (the
// row lock is released, nothing is saved) and send a clean JSON error.
class QuizApiError extends Exception {
    public $status;
    public function __construct($message, $status = 400) {
        parent::__construct($message);
        $this->status = $status;
    }
}

function quiz_config() {
    static $config = null;
    if ($config === null) {
        $path = __DIR__ . '/config.php';
        if (!file_exists($path)) {
            http_response_code(500);
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'error' => 'Server misconfigured: config.php is missing. Copy config.example.php to config.php and fill in your database details.']);
            exit;
        }
        $config = require $path;
    }
    return $config;
}

function quiz_db() {
    static $pdo = null;
    if ($pdo === null) {
        $c = quiz_config();
        $dsn = "mysql:host={$c['db_host']};dbname={$c['db_name']};charset={$c['db_charset']}";
        try {
            $pdo = new PDO($dsn, $c['db_user'], $c['db_pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        } catch (PDOException $e) {
            http_response_code(500);
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'error' => 'Database connection failed. Check config.php.']);
            exit;
        }
    }
    return $pdo;
}

// Current time in integer milliseconds, matching Date.now() on the JS side.
function quiz_now_ms() {
    return (int) round(microtime(true) * 1000);
}

function quiz_json_input() {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function quiz_send($payload, $status = 200) {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload);
    exit;
}

function quiz_error($message, $status = 400) {
    quiz_send(['ok' => false, 'error' => $message], $status);
}

// Runs $callback(&$state) inside a transaction that holds a row lock on the
// room, so two near-simultaneous requests (e.g. both players answering at
// once) are serialized instead of racing on a lost update. $callback
// receives the decoded state array by reference, may mutate it, and
// returns whatever the endpoint should send back to the client.
function quiz_with_room_lock($code, callable $callback) {
    $pdo = quiz_db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT host_id, status, state FROM rooms WHERE code = ? FOR UPDATE');
        $stmt->execute([$code]);
        $row = $stmt->fetch();
        if (!$row) {
            $pdo->rollBack();
            return null;
        }
        $state = json_decode($row['state'], true);
        $state['hostId'] = $row['host_id'];

        $result = $callback($state);

        $hostId = $state['hostId'];
        unset($state['hostId']);
        $status = $state['status'];
        $update = $pdo->prepare('UPDATE rooms SET status = ?, state = ?, updated_at = ? WHERE code = ?');
        $update->execute([$status, json_encode($state), quiz_now_ms(), $code]);

        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}
