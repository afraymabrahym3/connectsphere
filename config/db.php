<?php
/**
 * ConnectSphere — database connection.
 *
 * Defaults target a stock XAMPP installation (MySQL/MariaDB on 127.0.0.1:3306,
 * user "root", empty password). Override with environment variables if your
 * local setup differs:
 *   CONNECTSPHERE_DB_HOST, CONNECTSPHERE_DB_PORT, CONNECTSPHERE_DB_NAME,
 *   CONNECTSPHERE_DB_USER, CONNECTSPHERE_DB_PASS
 */

declare(strict_types=1);

// Variables are prefixed with $db so this file, which is required at global
// scope, never collides with page variables such as $user or $viewer.
$dbHost = getenv('CONNECTSPHERE_DB_HOST') ?: '127.0.0.1';
$dbPort = getenv('CONNECTSPHERE_DB_PORT') ?: '3306';
$dbName = getenv('CONNECTSPHERE_DB_NAME') ?: 'connectsphere';
$dbUser = getenv('CONNECTSPHERE_DB_USER') ?: 'root';
$dbPass = getenv('CONNECTSPHERE_DB_PASS');
if ($dbPass === false) {
    $dbPass = '';
}

$dbDsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $dbHost, $dbPort, $dbName);

$pdo = new PDO($dbDsn, $dbUser, $dbPass, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
]);

// Store and compare every DATETIME in UTC, matching PHP's default timezone
// set in src/bootstrap.php.
$pdo->exec("SET time_zone = '+00:00'");

// Some XAMPP MariaDB builds ship with a non-strict sql_mode, which silently
// turns invalid ENUM values into '' with a warning. Enable strict mode for
// this connection so bad data is rejected with an error instead, while keeping
// any modes the server already has (e.g. ONLY_FULL_GROUP_BY on MySQL 8).
$pdo->exec(
    "SET SESSION sql_mode = CONCAT_WS(',', NULLIF(@@SESSION.sql_mode, ''), "
    . "'STRICT_TRANS_TABLES', 'ERROR_FOR_DIVISION_BY_ZERO', 'NO_ENGINE_SUBSTITUTION')"
);

return $pdo;
