<?php
require __DIR__ . '/_bootstrap.php';

$input = quiz_json_input();
$code = strtoupper(trim($input['code'] ?? ''));
$playerId = $input['playerId'] ?? '';
$optionIndex = isset($input['optionIndex']) ? (int) $input['optionIndex'] : -1;
if (!$code || !$playerId) quiz_error('Некорректный запрос');
if ($optionIndex < 0 || $optionIndex > 3) quiz_error('Некорректный ответ');

$found = quiz_with_room_lock($code, function (&$state) use ($playerId, $optionIndex) {
    $now = quiz_now_ms();
    Game::touchPlayer($state, $playerId, $now);
    $recorded = Game::recordAnswer($state, $playerId, $optionIndex, $now);
    if ($recorded && Game::hasEveryoneAnswered($state, $now)) {
        Game::computeReveal($state);
    }
    return $recorded;
});

if ($found === null) quiz_error('Комната не найдена', 404);

quiz_send(['ok' => $found]);
