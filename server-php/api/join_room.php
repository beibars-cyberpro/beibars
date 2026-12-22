<?php
require __DIR__ . '/_bootstrap.php';

$input = quiz_json_input();
$code = strtoupper(trim($input['code'] ?? ''));
$name = quiz_sanitize_name($input['name'] ?? null);
if (!$name) quiz_error('Введите имя');
if (!$code) quiz_error('Введите код комнаты');

$playerId = Game::generatePlayerId();
$now = quiz_now_ms();

try {
    $hostId = quiz_with_room_lock($code, function (&$state) use ($playerId, $name, $now) {
        if ($state['status'] !== 'lobby') throw new QuizApiError('Игра уже началась');
        Game::addPlayer($state, $playerId, $name, $now);
        return $state['hostId'];
    });
} catch (QuizApiError $e) {
    quiz_error($e->getMessage(), $e->status);
}

if ($hostId === null) quiz_error('Комната не найдена', 404);

quiz_send(['ok' => true, 'code' => $code, 'playerId' => $playerId, 'hostId' => $hostId]);
