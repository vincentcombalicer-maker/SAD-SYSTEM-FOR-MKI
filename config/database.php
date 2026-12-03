<?php

if (!defined('APP_ROOT')) {
    http_response_code(404);
    exit;
}

function get_pdo_connection(): PDO
{
    static $connection = null;

    if ($connection instanceof PDO) {
        return $connection;
    }

    $username = getenv('DB_USER');
    if ($username === false || $username === '') {
        throw new RuntimeException('Set the DB_USER environment variable before connecting to MySQL.');
    }

    $host = getenv('DB_HOST');
    $database = getenv('DB_NAME');
    $password = getenv('DB_PASS');

    $host = $host === false || $host === '' ? '127.0.0.1' : $host;
    $database = $database === false || $database === '' ? 'metro_kitchen_db' : $database;
    $password = $password === false ? '' : $password;

    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $host, $database);
    $connection = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $connection;
}
