<?php

declare(strict_types=1);

namespace App\Tests;

use App\Database;
use App\Repository\EmailOutboxRepository;
use PDO;
use PHPUnit\Framework\TestCase;
use Throwable;

final class EmailOutboxRepositoryTest extends TestCase
{
    private ?PDO $pdo = null;
    private string $prefix = '';

    protected function setUp(): void
    {
        parent::setUp();

        try {
            $this->pdo = Database::connect();
            $this->prefix = 'outbox-' . bin2hex(random_bytes(8));
        } catch (Throwable $exception) {
            self::markTestSkipped('PostgreSQL integration database is not available.');
        }

        if ($this->pdo === null) {
            return;
        }

        $table = $this->pdo->query("SELECT to_regclass('public.email_outbox')");
        if ($table === false || $table->fetchColumn() === null) {
            self::markTestSkipped('email_outbox migration is not applied.');
        }

        $other = $this->pdo->prepare(
            "SELECT COUNT(*) FROM email_outbox
             WHERE status = 'pending' AND available_at <= NOW() AND recipient NOT LIKE :prefix",
        );
        $other->execute(['prefix' => $this->prefix . '%']);
        if ((int) $other->fetchColumn() > 0) {
            self::markTestSkipped('Other pending email_outbox rows exist in the integration database.');
        }
    }

    protected function tearDown(): void
    {
        if ($this->pdo !== null && $this->prefix !== '') {
            $statement = $this->pdo->prepare('DELETE FROM email_outbox WHERE recipient LIKE :prefix');
            $statement->execute(['prefix' => $this->prefix . '%']);
        }

        parent::tearDown();
    }

    public function testEnqueueClaimAndMarkSent(): void
    {
        $repository = new EmailOutboxRepository($this->pdo);
        $repository->enqueue('verification', $this->email('a'), '123456');
        $repository->enqueue('already_registered', $this->email('b'));

        $claimed = $repository->claimDue(10);

        self::assertCount(2, $claimed);
        self::assertSame('verification', $claimed[0]['kind']);
        self::assertSame('123456', $claimed[0]['code']);
        self::assertSame(1, $claimed[0]['attempts']);
        self::assertSame('already_registered', $claimed[1]['kind']);
        self::assertNull($claimed[1]['code']);

        $repository->markSent($claimed[0]['id']);
        $row = $this->fetchById($claimed[0]['id']);
        self::assertSame('sent', $row['status']);
        self::assertNull($row['code']);
        self::assertNotNull($row['sent_at']);
        self::assertNull($row['locked_at']);
    }

    public function testFailedDeliverySchedulesRetryAndCanBecomeTerminal(): void
    {
        $repository = new EmailOutboxRepository($this->pdo);
        $repository->enqueue('password_reset', $this->email('retry'), '654321');
        $entry = $repository->claimDue(10)[0];

        $repository->markFailed($entry['id'], 'RuntimeException', 30, false);
        $row = $this->fetchById($entry['id']);
        self::assertSame('pending', $row['status']);
        self::assertSame('654321', $row['code']);
        self::assertSame('RuntimeException', $row['last_error']);
        self::assertNull($row['locked_at']);

        $this->pdo->prepare(
            "UPDATE email_outbox SET available_at = NOW(), attempts = 2 WHERE id = :id",
        )->execute(['id' => $entry['id']]);
        $retry = $repository->claimDue(10)[0];
        self::assertSame(3, $retry['attempts']);

        $repository->markFailed($retry['id'], 'RuntimeException', 120, true);
        $failed = $this->fetchById($entry['id']);
        self::assertSame('failed', $failed['status']);
        self::assertNull($failed['code']);
        self::assertNull($failed['locked_at']);
        self::assertSame('RuntimeException', $failed['last_error']);
    }

    public function testStaleLocksAreRecoveredAndExhaustedAttemptsBecomeFailed(): void
    {
        $repository = new EmailOutboxRepository($this->pdo);
        $repository->enqueue('verification', $this->email('stale'), '111111');
        $repository->enqueue('verification', $this->email('exhausted'), '222222');
        $claimed = $repository->claimDue(10);
        $ids = array_column($claimed, 'id');

        $stale = $this->pdo->prepare(
            "UPDATE email_outbox
             SET locked_at = NOW() - INTERVAL '10 minutes', attempts = :attempts
             WHERE id = :id",
        );
        $stale->execute(['attempts' => 1, 'id' => $ids[0]]);
        $stale->execute(['attempts' => 3, 'id' => $ids[1]]);

        self::assertSame(2, $repository->recoverStaleLocks(300, 3));

        $requeued = $this->fetchById($ids[0]);
        self::assertSame('pending', $requeued['status']);
        self::assertSame('111111', $requeued['code']);
        self::assertNull($requeued['locked_at']);

        $failed = $this->fetchById($ids[1]);
        self::assertSame('failed', $failed['status']);
        self::assertNull($failed['code']);
        self::assertSame('stale lock', $failed['last_error']);
        self::assertNull($failed['locked_at']);
    }

    public function testPruneDeletesOnlyOldTerminalRows(): void
    {
        $repository = new EmailOutboxRepository($this->pdo);
        $repository->enqueue('verification', $this->email('old'), '333333');
        $repository->enqueue('verification', $this->email('new'), '444444');
        $claimed = $repository->claimDue(10);
        $repository->markSent($claimed[0]['id']);
        $repository->markSent($claimed[1]['id']);
        $this->pdo->prepare(
            "UPDATE email_outbox SET created_at = NOW() - INTERVAL '8 days' WHERE id = :id",
        )->execute(['id' => $claimed[0]['id']]);

        self::assertSame(1, $repository->prune(7));
        self::assertFalse($this->exists($claimed[0]['id']));
        self::assertTrue($this->exists($claimed[1]['id']));
    }

    private function email(string $suffix): string
    {
        return $this->prefix . '-' . $suffix . '@example.invalid';
    }

    private function fetchById(int $id): array
    {
        $statement = $this->pdo->prepare('SELECT * FROM email_outbox WHERE id = :id');
        $statement->execute(['id' => $id]);

        return $statement->fetch();
    }

    private function exists(int $id): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM email_outbox WHERE id = :id');
        $statement->execute(['id' => $id]);

        return $statement->fetchColumn() !== false;
    }
}
