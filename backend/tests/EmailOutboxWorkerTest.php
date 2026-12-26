<?php

declare(strict_types=1);

namespace App\Tests;

use App\Infrastructure\Mail\EmailOutboxWorker;
use App\Tests\Support\EmailOutboxRepositoryStub;
use App\Tests\Support\EmailSenderStub;
use App\Tests\Support\FailingEmailSenderStub;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class EmailOutboxWorkerTest extends TestCase
{
    public function testWorkerDeliversAllSupportedKindsAndPrunes(): void
    {
        $outbox = new EmailOutboxRepositoryStub();
        $outbox->entries = [
            ['id' => 1, 'kind' => 'verification', 'recipient' => 'a@example.com', 'code' => '123456', 'attempts' => 1],
            ['id' => 2, 'kind' => 'password_reset', 'recipient' => 'b@example.com', 'code' => '654321', 'attempts' => 1],
            ['id' => 3, 'kind' => 'already_registered', 'recipient' => 'c@example.com', 'code' => null, 'attempts' => 1],
        ];
        $outbox->recoverResult = 1;
        $outbox->pruneResult = 2;
        $sender = new EmailSenderStub();
        $worker = new EmailOutboxWorker($outbox, $sender);

        $stats = $worker->runOnce();

        self::assertSame([
            'claimed' => 3,
            'sent' => 3,
            'retried' => 0,
            'failed' => 0,
            'recovered' => 1,
            'pruned' => 2,
        ], $stats);
        self::assertSame([1, 2, 3], $outbox->sentIds);
        self::assertSame([], $outbox->failed);
        self::assertSame('123456', $sender->codes['a@example.com']);
        self::assertSame('654321', $sender->passwordResetCodes['b@example.com']);
        self::assertSame(['c@example.com'], $sender->alreadyRegisteredNotices);
        self::assertSame(1, $outbox->recoverCalls);
        self::assertSame(1, $outbox->pruneCalls);
    }

    public function testWorkerRetriesFailedDeliveryWithBackoff(): void
    {
        $outbox = new EmailOutboxRepositoryStub();
        $outbox->entries = [
            ['id' => 7, 'kind' => 'verification', 'recipient' => 'a@example.com', 'code' => '123456', 'attempts' => 1],
        ];
        $worker = new EmailOutboxWorker($outbox, new FailingEmailSenderStub());

        $stats = $worker->runOnce();

        self::assertSame(1, $stats['retried']);
        self::assertSame(0, $stats['failed']);
        self::assertSame([], $outbox->sentIds);
        self::assertSame([[
            'id' => 7,
            'error' => RuntimeException::class,
            'delay' => 30,
            'terminal' => false,
        ]], $outbox->failed);
    }

    public function testWorkerMarksFinalAttemptAsFailed(): void
    {
        $outbox = new EmailOutboxRepositoryStub();
        $outbox->entries = [
            ['id' => 8, 'kind' => 'password_reset', 'recipient' => 'b@example.com', 'code' => '654321', 'attempts' => 3],
        ];
        $worker = new EmailOutboxWorker($outbox, new FailingEmailSenderStub());

        $stats = $worker->runOnce();

        self::assertSame(0, $stats['retried']);
        self::assertSame(1, $stats['failed']);
        self::assertSame(true, $outbox->failed[0]['terminal']);
        self::assertSame(8, $outbox->failed[0]['id']);
    }

    public function testWorkerRejectsUnavailableSmtpBeforeClaimingMessages(): void
    {
        $outbox = new EmailOutboxRepositoryStub();
        $worker = new EmailOutboxWorker($outbox, new EmailSenderStub(false));

        $this->expectException(RuntimeException::class);

        try {
            $worker->runOnce();
        } finally {
            self::assertSame(0, $outbox->recoverCalls);
        }
    }
}
