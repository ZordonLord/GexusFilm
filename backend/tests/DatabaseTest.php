<?php

declare(strict_types=1);

namespace App\Tests;

use App\Database;
use PHPUnit\Framework\TestCase;
use Throwable;

final class DatabaseTest extends TestCase
{
    public function testPingReturnsTrueWhenDatabaseIsReachable(): void
    {
        try {
            Database::connect()->query('SELECT 1');
        } catch (Throwable $exception) {
            self::markTestSkipped('PostgreSQL integration database is not available.');
        }

        self::assertTrue(Database::ping());
    }

    public function testPingReturnsFalseWhenDatabaseIsUnreachable(): void
    {
        // Явно поднимаем .env до подмены порта, чтобы восстановить исходное значение.
        $originalPort = (string) \db_config()['port'];
        putenv('DB_PORT=1');

        try {
            self::assertFalse(Database::ping());
        } finally {
            putenv('DB_PORT=' . $originalPort);
        }
    }
}
