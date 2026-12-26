<?php

declare(strict_types=1);

namespace App\Tests;

use App\Database;
use App\Repository\RememberTokenRepository;
use PDO;
use PHPUnit\Framework\TestCase;
use Throwable;

final class RememberTokenRepositoryTest extends TestCase
{
    private ?PDO $pdo = null;
    private int $userId = 0;
    private string $email = '';

    protected function setUp(): void
    {
        parent::setUp();

        try {
            $this->pdo = Database::connect();
        } catch (Throwable $exception) {
            self::markTestSkipped('PostgreSQL integration database is not available.');
        }

        $table = $this->pdo->query("SELECT to_regclass('public.remember_tokens')");
        if ($table === false || $table->fetchColumn() === null) {
            self::markTestSkipped('remember_tokens migration is not applied.');
        }

        $this->email = 'remember-' . bin2hex(random_bytes(8)) . '@example.com';
        $statement = $this->pdo->prepare(
            "INSERT INTO users (email, password_hash, email_verified_at)
             VALUES (:email, 'hash', NOW()) RETURNING id"
        );
        $statement->execute(['email' => $this->email]);
        $this->userId = (int) $statement->fetchColumn();
    }

    protected function tearDown(): void
    {
        if ($this->pdo !== null && $this->userId > 0) {
            $this->pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $this->userId]);
        }

        parent::tearDown();
    }

    public function testIssueConsumeAndExtension(): void
    {
        $repository = new RememberTokenRepository($this->pdo);
        $issued = $repository->issue($this->userId, 3);

        self::assertMatchesRegularExpression('/^[a-f0-9]{32}:[a-f0-9]{64}$/', $issued['token']);
        self::assertGreaterThan(time() + 29 * 86400, $issued['expires_at']);

        $row = $this->pdo->query(
            'SELECT validator_hash FROM remember_tokens WHERE selector = ' . $this->pdo->quote($issued['selector'])
        )->fetch();
        self::assertSame(hash('sha256', explode(':', $issued['token'], 2)[1]), $row['validator_hash']);

        $consumed = $repository->consume($issued['token']);
        self::assertSame($this->userId, $consumed['user_id']);
        self::assertSame(3, $consumed['session_version']);
        self::assertSame($issued['selector'], $consumed['selector']);

        $this->pdo->prepare(
            "UPDATE remember_tokens SET expires_at = NOW() + INTERVAL '1 minute' WHERE selector = :selector"
        )->execute(['selector' => $issued['selector']]);
        $extended = $repository->extend($issued['selector'], 30);
        self::assertNotNull($extended);
        self::assertGreaterThan(time() + 29 * 86400, $extended);
        self::assertSame($issued['selector'], $repository->consume($issued['token'])['selector']);

        self::assertNull($repository->consume($issued['selector'] . ':' . str_repeat('0', 64)));
        self::assertNull($repository->consume('invalid'));
        self::assertNull($repository->consume(str_repeat('a', 32) . ':' . str_repeat('b', 64)));

        $repository->revokeBySelector($issued['selector']);
        self::assertNull($repository->consume($issued['token']));
        self::assertNull($repository->extend($issued['selector'], 30));
    }

    public function testExpiredTokenIsRejectedAndPruned(): void
    {
        $repository = new RememberTokenRepository($this->pdo);
        $expired = $repository->issue($this->userId, 0);
        $active = $repository->issue($this->userId, 0);

        $this->pdo->prepare(
            "UPDATE remember_tokens SET expires_at = NOW() - INTERVAL '1 minute' WHERE selector = :selector"
        )->execute(['selector' => $expired['selector']]);

        self::assertSame(1, $repository->countExpired());
        self::assertNull($repository->consume($expired['token']));
        self::assertSame(0, $repository->countExpired());
        self::assertNotNull($repository->consume($active['token']));
    }

    public function testRevokeAllAndCascadeOnUserDelete(): void
    {
        $repository = new RememberTokenRepository($this->pdo);
        $first = $repository->issue($this->userId, 0);
        $second = $repository->issue($this->userId, 0);

        $repository->revokeAllForUser($this->userId);
        self::assertNull($repository->consume($first['token']));
        self::assertNull($repository->consume($second['token']));

        $third = $repository->issue($this->userId, 0);
        $this->pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $this->userId]);
        $this->userId = 0;
        self::assertNull($repository->consume($third['token']));
    }
}
