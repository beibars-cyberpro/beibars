<?php
require __DIR__ . '/_bootstrap.php';

const MIN_PLAYERS_TO_START = 2;
const MAX_QUESTION_COUNT = 40;
const MIN_QUESTION_COUNT = 3;

$input = quiz_json_input();
$code = strtoupper(trim($input['code'] ?? ''));
$playerId = $input['playerId'] ?? '';
if (!$code || !$playerId) quiz_error('Некорректный запрос');

$requestedCount = isset($input['questionCount']) ? (int) $input['questionCount'] : Game::DEFAULT_QUESTION_COUNT;
$questionCount = max(MIN_QUESTION_COUNT, min(MAX_QUESTION_COUNT, $requestedCount ?: Game::DEFAULT_QUESTION_COUNT));
$topics = isset($input['topics']) && is_array($input['topics']) ? $input['topics'] : [];

try {
    $found = quiz_with_room_lock($code, function (&$state) use ($playerId, $questionCount, $topics) {
        if ($state['hostId'] !== $playerId) throw new QuizApiError('Только хост может начать игру');

        $now = quiz_now_ms();
        Game::touchPlayer($state, $playerId, $now);
        if (count(Game::connectedPlayers($state, $now)) < MIN_PLAYERS_TO_START) {
            throw new QuizApiError('Нужно минимум ' . MIN_PLAYERS_TO_START . ' игрока');
        }

        $questions = Questions::getRandomQuestions($questionCount, $topics);
        if (count($questions) < MIN_QUESTION_COUNT) {
            throw new QuizApiError('Недостаточно вопросов для выбранных тем');
        }

        Game::startGame($state, $questions);
        Game::nextQuestion($state, $now);
        return true;
    });
} catch (QuizApiError $e) {
    quiz_error($e->getMessage(), $e->status);
}

if ($found === null) quiz_error('Комната не найдена', 404);

quiz_send(['ok' => true]);
