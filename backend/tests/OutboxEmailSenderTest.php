<?php

declare(strict_types=1);

namespace App\Tests;

use App\Infrastructure\Mail\OutboxEmailSender;
use App\Tests\Support\EmailOutboxRepositoryStub;
use PHPUnit\Framework\TestCase;

final class OutboxEmailSenderTest extends TestCase
{
    public function testSenderEnqueuesMessagesWithoutCallingSmtp(): void
    {
        $outbox = new EmailOutboxRepositoryStub();
        $sender = new OutboxEmailSender($outbox, $this->mailConfig());

        self::assertTrue($sender->isAvailable());

        $sender->sendVerificationCode('user@example.com', '123456');
        $sender->sendPasswordResetCode('user@example.com', '654321');
        $sender->sendAlreadyRegisteredNotice('user@example.com');

        self::assertSame([
            ['kind' => 'verification', 'recipient' => 'user@example.com', 'code' => '123456'],
            ['kind' => 'password_reset', 'recipient' => 'user@example.com', 'code' => '654321'],
            ['kind' => 'already_registered', 'recipient' => 'user@example.com', 'code' => null],
        ], $outbox->enqueued);
    }

    public function testSenderAvailabilityFollowsSmtpConfiguration(): void
    {
        $outbox = new EmailOutboxRepositoryStub();
        $sender = new OutboxEmailSender($outbox, [
            'host' => '',
            'port' => 587,
            'username' => '',
            'password' => '',
            'encryption' => 'tls',
            'from_address' => 'noreply@example.com',
            'from_name' => 'GexusFilm',
        ]);

        self::assertFalse($sender->isAvailable());
    }

    /** @return array<string, mixed> */
    private function mailConfig(): array
    {
        return [
            'host' => 'smtp.example.com',
            'port' => 587,
            'username' => 'smtp-user',
            'password' => 'smtp-password',
            'encryption' => 'tls',
            'from_address' => 'noreply@example.com',
            'from_name' => 'GexusFilm',
        ];
    }
}
