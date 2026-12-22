<?php
require __DIR__ . '/_bootstrap.php';
quiz_maybe_cleanup_old_rooms();

$input = quiz_json_input();
$name = quiz_sanitize_name($input['name'] ?? null);
if (!$name) quiz_error('Введите имя');

$playerId = Game::generatePlayerId();
$now = quiz_now_ms();
$state = Game::freshState($playerId);
Game::addPlayer($state, $playerId, $name, $now);

$pdo = quiz_db();
$attempts = 0;
while (true) {
    $attempts++;
    $code = Game::generateRoomCode();
    try {
        $stmt = $pdo->prepare('INSERT INTO rooms (code, host_id, status, state, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->execute([$code, $playerId, $state['status'], json_encode($state), $now, $now]);
        break;
    } catch (PDOException $e) {
        if ($e->getCode() === '23000' && $attempts < 10) continue; // code collision, retry
        quiz_error('Не удалось создать комнату, попробуйте ещё раз', 500);
    }
}

quiz_send(['ok' => true, 'code' => $code, 'playerId' => $playerId, 'hostId' => $playerId]);
