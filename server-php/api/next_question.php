<?php
require __DIR__ . '/_bootstrap.php';

$input = quiz_json_input();
$code = strtoupper(trim($input['code'] ?? ''));
$playerId = $input['playerId'] ?? '';
if (!$code || !$playerId) quiz_error('Некорректный запрос');

try {
    $found = quiz_with_room_lock($code, function (&$state) use ($playerId) {
        if ($state['hostId'] !== $playerId) throw new QuizApiError('Только хост может продолжить');
        if ($state['status'] !== 'reveal') throw new QuizApiError('Ещё не время для следующего вопроса');

        if (Game::isLastQuestion($state)) {
            $state['status'] = 'finished';
        } else {
            Game::nextQuestion($state, quiz_now_ms());
        }
        return true;
    });
} catch (QuizApiError $e) {
    quiz_error($e->getMessage(), $e->status);
}

if ($found === null) quiz_error('Комната не найдена', 404);

quiz_send(['ok' => true]);
