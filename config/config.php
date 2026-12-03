<?php

if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__));
}

if (!defined('APP_BASE_URL')) {
    $baseUrl = getenv('APP_BASE_URL');
    if ($baseUrl === false || $baseUrl === '') {
        $baseUrl = '/WebDev/SAD%20SYSTEM%20FOR%20MKI';
    }

    define('APP_BASE_URL', rtrim($baseUrl, '/'));
}

require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/database.php';
