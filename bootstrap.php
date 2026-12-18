<?php

declare(strict_types=1);

use Dotenv\Dotenv;

require_once __DIR__ . '/vendor/autoload.php';

Dotenv::createImmutable(__DIR__)->safeLoad();

function app_env(string $key, ?string $default = null): string
{
    $value = $_ENV[$key] ?? $default;

    if ($value === null || $value === '') {
        throw new RuntimeException("Environment variable {$key} is required.");
    }

    return $value;
}

function app_database(): PDO
{
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        app_env('MYSQL_HOST', '127.0.0.1'),
        app_env('MYSQL_PORT', '3306'),
        app_env('MYSQL_DATABASE'),
    );

    return new PDO(
        $dsn,
        app_env('MYSQL_USERNAME'),
        app_env('MYSQL_PASSWORD'),
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ],
    );
}
