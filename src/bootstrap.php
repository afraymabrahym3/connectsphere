<?php
/**
 * ConnectSphere — application bootstrap.
 * Every page and action script starts by requiring this file.
 */

declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');

    session_name('connectsphere_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

date_default_timezone_set('UTC');

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/friends.php';
require_once __DIR__ . '/groups.php';
require_once __DIR__ . '/posts.php';
require_once __DIR__ . '/uploads.php';
require_once __DIR__ . '/views.php';

try {
    $pdo = require __DIR__ . '/../config/db.php';
} catch (Throwable $e) {
    http_response_code(500);
    $dbErrorMessage = $e->getMessage();
    require __DIR__ . '/../templates/db_error.php';
    exit;
}

$GLOBALS['pdo'] = $pdo;
