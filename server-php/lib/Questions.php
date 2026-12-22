<?php
// Mirrors server/src/questions.js: loads every topic file from the shared
// /questions directory (same JSON files the Node server and the Telegram
// build already use), validates them, and picks random subsets for a game.

class Questions {
    const TOPIC_FILES = [
        'quantitative-methods.json',
        'economics.json',
        'financial-statement-analysis.json',
        'corporate-issuers.json',
        'equity-investments.json',
        'fixed-income.json',
        'derivatives.json',
        'alternative-investments.json',
        'portfolio-management.json',
        'ethics.json',
        'macro-central-banks.json',
        'big-bang-theory.json',
        'us-politics.json',
        'central-asian-politics.json',
        'kazakh-celebrities.json',
        'world-economics.json',
        'seerah.json',
    ];

    private static $cache = null;

    private static function questionsDir() {
        // server-php/ and questions/ are siblings in the repo — keep that
        // layout when you upload via FTP (the questions/ folder must sit
        // right next to server-php/ on the hosting account too).
        return __DIR__ . '/../../questions';
    }

    private static function validate($q) {
        $problems = [];
        if (!is_array($q)) return ['not an object'];
        if (empty($q['id']) || !is_string($q['id'])) $problems[] = 'missing id';
        if (empty($q['topic']) || !is_string($q['topic'])) $problems[] = 'missing topic';
        if (empty($q['question']) || !is_string($q['question'])) $problems[] = 'missing question text';
        if (!isset($q['options']) || !is_array($q['options']) || count($q['options']) !== 4) {
            $problems[] = 'options must be an array of 4';
        }
        if (!isset($q['correctIndex']) || !is_int($q['correctIndex']) || $q['correctIndex'] < 0 || $q['correctIndex'] > 3) {
            $problems[] = 'correctIndex must be an integer 0-3';
        }
        return $problems;
    }

    private static function loadAll() {
        $all = [];
        $seenIds = [];
        $dir = self::questionsDir();

        foreach (self::TOPIC_FILES as $file) {
            $fullPath = $dir . '/' . $file;
            if (!file_exists($fullPath)) continue;

            $parsed = json_decode(file_get_contents($fullPath), true);
            if (!is_array($parsed)) continue;

            foreach ($parsed as $q) {
                if (count(self::validate($q)) > 0) continue;
                if (isset($seenIds[$q['id']])) continue;
                $seenIds[$q['id']] = true;
                $all[] = $q;
            }
        }

        return $all;
    }

    public static function getAllQuestions() {
        if (self::$cache === null) self::$cache = self::loadAll();
        return self::$cache;
    }

    public static function getTopics() {
        $topics = [];
        foreach (self::getAllQuestions() as $q) $topics[$q['topic']] = true;
        $list = array_keys($topics);
        sort($list);
        return $list;
    }

    private static function shuffle($array) {
        for ($i = count($array) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$array[$i], $array[$j]] = [$array[$j], $array[$i]];
        }
        return $array;
    }

    public static function getRandomQuestions($count, $topics) {
        $bank = self::getAllQuestions();
        $pool = $bank;
        if (is_array($topics) && count($topics) > 0) {
            $filtered = array_values(array_filter($bank, function ($q) use ($topics) {
                return in_array($q['topic'], $topics, true);
            }));
            if (count($filtered) >= $count) $pool = $filtered;
        }
        $shuffled = self::shuffle($pool);
        return array_slice($shuffled, 0, $count);
    }
}
