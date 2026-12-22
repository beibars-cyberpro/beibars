<?php
// SETUP: copy this file to "config.php" in this same folder, then fill in
// your real database details from cPanel -> MySQL Databases.
// config.php is gitignored, so these details never end up on GitHub.

return [
    // Usually "localhost" on shared hosting.
    'db_host' => 'localhost',

    // cPanel prefixes these with your account username, e.g. "user_quizdb".
    'db_name' => 'your_db_name',
    'db_user' => 'your_db_user',
    'db_pass' => 'your_db_password',

    // Leave as-is unless your host told you otherwise.
    'db_charset' => 'utf8mb4',
];
