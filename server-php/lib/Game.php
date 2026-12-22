<?php
// Mirrors server/src/gameManager.js, operating on a plain associative array
// ("state") instead of a JS class instance, since PHP has nothing like a
// long-lived in-memory Room — state is decoded from MySQL, mutated here,
// and re-encoded by the caller (see db.php: quiz_with_room_lock).

class Game {
    const QUESTION_TIME_LIMIT_MS = 30000;
    const DEFAULT_QUESTION_COUNT = 10;
    const ROOM_CODE_CHARS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // no 0/O/1/I ambiguity
    // A player who hasn't polled/acted in this long is treated as disconnected.
    const PRESENCE_TIMEOUT_MS = 12000;

    public static function generateRoomCode() {
        $chars = self::ROOM_CODE_CHARS;
        $code = '';
        for ($i = 0; $i < 4; $i++) {
            $code .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $code;
    }

    public static function generatePlayerId() {
        return bin2hex(random_bytes(16));
    }

    public static function freshState($hostId) {
        return [
            'status' => 'lobby', // lobby | question | reveal | finished
            'players' => [], // playerId => {id, name, score, lastSeenAt}
            'questions' => [],
            'currentIndex' => -1,
            'currentQuestionView' => null,
            'questionStartedAt' => null,
            'answers' => [], // playerId => {optionIndex, timeMs}
            'lastReveal' => null,
            'createdAt' => quiz_now_ms(),
        ];
    }

    public static function addPlayer(&$state, $id, $name, $now) {
        $state['players'][$id] = ['id' => $id, 'name' => $name, 'score' => 0, 'lastSeenAt' => $now];
    }

    public static function touchPlayer(&$state, $id, $now) {
        if (isset($state['players'][$id])) $state['players'][$id]['lastSeenAt'] = $now;
    }

    public static function playersList($state) {
        return array_values($state['players']);
    }

    // A player counts as connected if we've heard from them (poll or
    // action) recently — there's no live socket to tell us instantly.
    public static function connectedPlayers($state, $now) {
        return array_values(array_filter($state['players'], function ($p) use ($now) {
            return ($now - $p['lastSeenAt']) < self::PRESENCE_TIMEOUT_MS;
        }));
    }

    public static function shuffleQuestionOptions($question) {
        $order = [0, 1, 2, 3];
        for ($i = 3; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$order[$i], $order[$j]] = [$order[$j], $order[$i]];
        }
        $options = [];
        foreach ($order as $i) $options[] = $question['options'][$i];
        return array_merge($question, [
            'options' => $options,
            'correctIndex' => array_search($question['correctIndex'], $order, true),
        ]);
    }

    public static function startGame(&$state, $questions) {
        $state['questions'] = $questions;
        $state['currentIndex'] = -1;
        $state['currentQuestionView'] = null;
        $state['lastReveal'] = null;
        foreach ($state['players'] as &$p) $p['score'] = 0;
        unset($p);
    }

    public static function nextQuestion(&$state, $now) {
        $state['currentIndex'] += 1;
        $state['answers'] = [];
        $state['questionStartedAt'] = $now;
        $state['status'] = 'question';
        $state['lastReveal'] = null;
        $state['currentQuestionView'] = self::shuffleQuestionOptions($state['questions'][$state['currentIndex']]);
        return $state['currentQuestionView'];
    }

    public static function recordAnswer(&$state, $playerId, $optionIndex, $now) {
        if ($state['status'] !== 'question') return false;
        if (isset($state['answers'][$playerId])) return false;
        $elapsed = $now - $state['questionStartedAt'];
        $timeMs = max(0, min($elapsed, self::QUESTION_TIME_LIMIT_MS));
        $state['answers'][$playerId] = ['optionIndex' => $optionIndex, 'timeMs' => $timeMs];
        return true;
    }

    public static function hasEveryoneAnswered($state, $now) {
        $connected = self::connectedPlayers($state, $now);
        if (count($connected) === 0) return false;
        foreach ($connected as $p) {
            if (!isset($state['answers'][$p['id']])) return false;
        }
        return true;
    }

    public static function computeRoundResults($question, $answers, $players) {
        $results = [];
        $pointsByPlayer = [];
        $correctEntries = [];

        foreach ($players as $player) {
            $answer = isset($answers[$player['id']]) ? $answers[$player['id']] : null;
            $correct = $answer !== null && $answer['optionIndex'] === $question['correctIndex'];
            $results[] = [
                'playerId' => $player['id'],
                'name' => $player['name'],
                'optionIndex' => $answer ? $answer['optionIndex'] : null,
                'timeMs' => $answer ? $answer['timeMs'] : null,
                'correct' => $correct,
                'pointsAwarded' => 0,
            ];
            if ($correct) $correctEntries[] = ['playerId' => $player['id'], 'timeMs' => $answer['timeMs']];
        }

        if (count($correctEntries) > 0) {
            usort($correctEntries, function ($a, $b) { return $a['timeMs'] <=> $b['timeMs']; });
            $winnerId = $correctEntries[0]['playerId'];
            $pointsByPlayer[$winnerId] = 1;
            foreach ($results as &$r) {
                if ($r['playerId'] === $winnerId) $r['pointsAwarded'] = 1;
            }
            unset($r);
        }

        return ['results' => $results, 'pointsByPlayer' => $pointsByPlayer];
    }

    public static function computeReveal(&$state) {
        $question = $state['currentQuestionView'];
        ['results' => $results, 'pointsByPlayer' => $pointsByPlayer] =
            self::computeRoundResults($question, $state['answers'], self::playersList($state));

        foreach ($pointsByPlayer as $playerId => $points) {
            if (isset($state['players'][$playerId])) $state['players'][$playerId]['score'] += $points;
        }

        $state['status'] = 'reveal';
        $reveal = [
            'questionIndex' => $state['currentIndex'],
            'correctIndex' => $question['correctIndex'],
            'explanation' => isset($question['explanation']) ? $question['explanation'] : null,
            'results' => $results,
            'scores' => array_map(function ($p) {
                return ['playerId' => $p['id'], 'name' => $p['name'], 'score' => $p['score']];
            }, self::playersList($state)),
        ];
        $state['lastReveal'] = $reveal;
        return $reveal;
    }

    public static function isLastQuestion($state) {
        return $state['currentIndex'] >= count($state['questions']) - 1;
    }
}
