<?php
// The polling endpoint: the app calls this roughly once a second instead of
// listening for Socket.io push events. It always returns the room's full
// current picture, and — since PHP has no background timer — it's also the
// place that lazily notices "30s elapsed, nobody's advanced this question"
// and reveals it right there, exactly like the Node server's setTimeout did.
require __DIR__ . '/_bootstrap.php';

$code = strtoupper(trim($_GET['code'] ?? ''));
$playerId = $_GET['playerId'] ?? '';
if (!$code || !$playerId) quiz_error('Некорректный запрос');

$payload = quiz_with_room_lock($code, function (&$state) use ($playerId) {
    $now = quiz_now_ms();
    Game::touchPlayer($state, $playerId, $now);

    if ($state['status'] === 'question') {
        $elapsed = $now - $state['questionStartedAt'];
        if ($elapsed >= Game::QUESTION_TIME_LIMIT_MS || Game::hasEveryoneAnswered($state, $now)) {
            Game::computeReveal($state);
        }
    }

    $players = array_map(function ($p) use ($now) {
        return [
            'id' => $p['id'],
            'name' => $p['name'],
            'score' => $p['score'],
            'connected' => ($now - $p['lastSeenAt']) < Game::PRESENCE_TIMEOUT_MS,
        ];
    }, Game::playersList($state));

    $out = [
        'ok' => true,
        'status' => $state['status'],
        'hostId' => $state['hostId'],
        'players' => $players,
        'totalQuestions' => count($state['questions']),
        'currentIndex' => $state['currentIndex'],
    ];

    if ($state['status'] === 'question' || $state['status'] === 'reveal') {
        $q = $state['currentQuestionView'];
        $out['question'] = [
            'index' => $state['currentIndex'],
            'total' => count($state['questions']),
            'topic' => $q['topic'],
            'question' => $q['question'],
            'options' => $q['options'],
            'timeLimitMs' => Game::QUESTION_TIME_LIMIT_MS,
            'startedAt' => $state['questionStartedAt'],
        ];
    }

    if ($state['status'] === 'reveal') {
        $out['reveal'] = $state['lastReveal'];
    }

    if ($state['status'] === 'finished') {
        $out['scores'] = array_map(function ($p) {
            return ['playerId' => $p['id'], 'name' => $p['name'], 'score' => $p['score']];
        }, Game::playersList($state));
    }

    return $out;
});

if ($payload === null) quiz_error('Комната не найдена', 404);

quiz_send($payload);
