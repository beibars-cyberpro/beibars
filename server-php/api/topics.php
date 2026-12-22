<?php
require __DIR__ . '/_bootstrap.php';
quiz_send(['topics' => Questions::getTopics()]);
