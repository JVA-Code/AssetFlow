<?php

require_once __DIR__ . '/../vendor/autoload.php';

use Core\System\Api;
use Core\System\Config;

try {
    // Load .env and timezone
    Config::load(__DIR__ . '/../.env');
    date_default_timezone_set(Config::get('APP_TIMEZONE', 'Asia/Manila'));

    // Initialize API class
    $API = new Api();

    // Handle incoming request
    exit($API->handleIncomingRequests());
} catch (Throwable $e) {
    // Log exception
    file_put_contents(
        __DIR__ . '/Logs/exception_log.txt',
        '[' . date('Y-m-d H:i:s') . "]\n" . $e . "\n" . PHP_EOL,
        FILE_APPEND | LOCK_EX
    );

    http_response_code(500);
    header('Content-Type: application/json');

    exit(json_encode([
        'status' => 'fail',
        'message' => 'Internal Server Error.'
    ]));
}
