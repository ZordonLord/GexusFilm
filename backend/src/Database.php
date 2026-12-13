<?php

declare(strict_types=1);

namespace App;

use PDO;
use Throwable;

require_once __DIR__ . '/config.php';

class Database
{
    private const CONNECT_TIMEOUT_SECONDS = 3;

    public static function connect(): PDO
    {
        $config = db_config();

        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s;connect_timeout=%d',
            $config['host'],
            $config['port'],
            $config['database'],
            self::CONNECT_TIMEOUT_SECONDS
        );

        return new PDO($dsn, $config['user'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    public static function ping(): bool
    {
        try {
            self::connect()->query('SELECT 1');

            return true;
        } catch (Throwable $exception) {
            // Текст ошибки может содержать хост/пользователя, поэтому в лог идёт только класс.
            error_log('Database readiness check failed: ' . $exception::class);

            return false;
        }
    }
}
